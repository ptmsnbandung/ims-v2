<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class WebPushService
{
    public static function ensureTables(): void
    {
        if (!Schema::hasTable('tb_wa_push_config')) {
            Schema::create('tb_wa_push_config', function ($table) {
                $table->id();
                $table->string('public_key', 255);
                $table->text('private_key_pem');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('tb_wa_push_subscriptions')) {
            Schema::create('tb_wa_push_subscriptions', function ($table) {
                $table->id();
                $table->string('user_id', 64)->nullable()->index();
                $table->string('endpoint_hash', 64)->unique();
                $table->text('endpoint');
                $table->string('p256dh', 255);
                $table->string('auth', 255);
                $table->string('user_agent', 255)->nullable();
                $table->timestamps();
            });
        }
    }

    public function getVapidKeys(): ?array
    {
        self::ensureTables();

        $row = DB::table('tb_wa_push_config')->where('id', 1)->first();
        if ($row && !empty($row->public_key) && !empty($row->private_key_pem)) {
            return [
                'public_key'      => $row->public_key,
                'private_key_pem' => $row->private_key_pem,
            ];
        }

        $keyRes = $this->createEcKey();
        if (!$keyRes) {
            Log::error('WebPushService: Failed to generate VAPID EC P-256 keypair');
            return null;
        }

        $details = openssl_pkey_get_details($keyRes);
        $rawPub = "\x04"
            . str_pad($details['ec']['x'], 32, "\x00", STR_PAD_LEFT)
            . str_pad($details['ec']['y'], 32, "\x00", STR_PAD_LEFT);

        $privPem = '';
        openssl_pkey_export($keyRes, $privPem, null, $this->opensslConfig());
        $publicKey = $this->b64url($rawPub);

        DB::table('tb_wa_push_config')->updateOrInsert(
            ['id' => 1],
            [
                'public_key'      => $publicKey,
                'private_key_pem' => $privPem,
                'created_at'      => now(),
                'updated_at'      => now(),
            ]
        );

        return [
            'public_key'      => $publicKey,
            'private_key_pem' => $privPem,
        ];
    }

    public function saveSubscription(string $endpoint, string $p256dh, string $auth, ?string $userId = null, ?string $userAgent = null): void
    {
        self::ensureTables();

        $hash = hash('sha256', $endpoint);
        $exists = DB::table('tb_wa_push_subscriptions')->where('endpoint_hash', $hash)->exists();

        $data = [
            'user_id'    => $userId,
            'endpoint'   => $endpoint,
            'p256dh'     => $p256dh,
            'auth'       => $auth,
            'user_agent' => $userAgent ? mb_substr($userAgent, 0, 250) : null,
            'updated_at' => now(),
        ];

        if ($exists) {
            DB::table('tb_wa_push_subscriptions')->where('endpoint_hash', $hash)->update($data);
        } else {
            $data['endpoint_hash'] = $hash;
            $data['created_at'] = now();
            DB::table('tb_wa_push_subscriptions')->insert($data);
        }
    }

    public function removeSubscription(string $endpoint): void
    {
        if (!Schema::hasTable('tb_wa_push_subscriptions')) {
            return;
        }
        DB::table('tb_wa_push_subscriptions')->where('endpoint_hash', hash('sha256', $endpoint))->delete();
    }

    public function sendToAll(string $title, string $body, string $url = '/admin/whatsapp-chat', ?string $tag = null): array
    {
        $result = ['sent' => 0, 'total' => 0, 'last_http' => 0, 'last_error' => ''];
        try {
            if (!Schema::hasTable('tb_wa_push_subscriptions')) {
                $result['last_error'] = 'Tabel tb_wa_push_subscriptions belum ada.';
                return $result;
            }

            $subs = DB::table('tb_wa_push_subscriptions')->get();
            $result['total'] = $subs->count();
            if ($subs->isEmpty()) {
                $result['last_error'] = 'Belum ada device terdaftar untuk Web Push.';
                return $result;
            }

            $vapid = $this->getVapidKeys();
            if (!$vapid) {
                $result['last_error'] = 'Gagal membuat/membaca VAPID keypair OpenSSL.';
                return $result;
            }

            $payload = json_encode([
                'title' => $title,
                'body'  => $body,
                'url'   => $url,
                'tag'   => $tag ?: ('ims-wa-' . time()),
                'icon'  => '/icons/wa-notif-icon.png?v=2',
                'badge' => '/icons/wa-badge.png?v=2',
            ], JSON_UNESCAPED_UNICODE);

            foreach ($subs as $sub) {
                $one = $this->sendOne($sub->endpoint, $sub->p256dh, $sub->auth, $payload, $vapid);
                $result['last_http'] = $one['http'];
                if ($one['http'] >= 200 && $one['http'] < 300) {
                    $result['sent']++;
                } else {
                    $result['last_error'] = $one['error'];
                    if ($one['http'] === 404 || $one['http'] === 410) {
                        DB::table('tb_wa_push_subscriptions')->where('id', $sub->id)->delete();
                    }
                }
            }

            return $result;
        } catch (\Throwable $e) {
            Log::warning('WebPushService sendToAll error: ' . $e->getMessage());
            $result['last_error'] = $e->getMessage();
            return $result;
        }
    }

    protected function sendOne(string $endpoint, string $p256dhB64, string $authB64, string $payload, array $vapid): array
    {
        $encrypted = $this->encryptPayload($payload, $p256dhB64, $authB64);
        if ($encrypted === null) {
            return ['http' => 0, 'error' => 'Gagal mengenkripsi payload Web Push (aes128gcm).'];
        }

        $jwt = $this->createVapidJwt($endpoint, $vapid['private_key_pem']);
        if ($jwt === null) {
            return ['http' => 0, 'error' => 'Gagal menandatangani VAPID JWT (ES256).'];
        }

        $headers = [
            'Content-Type: application/octet-stream',
            'Content-Encoding: aes128gcm',
            'TTL: 86400',
            'Urgency: high',
            'Authorization: vapid t=' . $jwt . ', k=' . $vapid['public_key'],
        ];

        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $encrypted,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_1_1,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_CONNECTTIMEOUT => 4,
        ]);

        $resp = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($httpCode < 200 || $httpCode >= 300) {
            $errMsg = trim("HTTP {$httpCode} {$err} " . (is_string($resp) ? $resp : ''));
            Log::warning("WebPushService push failed: {$errMsg}");
            return ['http' => $httpCode, 'error' => $errMsg];
        }

        return ['http' => $httpCode, 'error' => ''];
    }

    public function encryptPayload(string $payload, string $p256dhB64, string $authB64): ?string
    {
        $uaPublic = $this->b64urlDecode($p256dhB64);
        $authSecret = $this->b64urlDecode($authB64);

        if (strlen($uaPublic) !== 65 || strlen($authSecret) !== 16) {
            return null;
        }

        $asKey = $this->createEcKey();
        if (!$asKey) {
            return null;
        }

        $asDetails = openssl_pkey_get_details($asKey);
        $asPublic = "\x04"
            . str_pad($asDetails['ec']['x'], 32, "\x00", STR_PAD_LEFT)
            . str_pad($asDetails['ec']['y'], 32, "\x00", STR_PAD_LEFT);

        // Wrap raw 65-byte uncompressed P-256 public key into SubjectPublicKeyInfo PEM
        $spkiDer = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $uaPublic;
        $uaPem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spkiDer), 64, "\n") . "-----END PUBLIC KEY-----\n";
        $uaKey = openssl_pkey_get_public($uaPem);
        if (!$uaKey) {
            return null;
        }

        $sharedSecret = openssl_pkey_derive($uaKey, $asKey, 32);
        if ($sharedSecret === false) {
            return null;
        }

        // RFC 8291 key derivation
        $prkKey = hash_hmac('sha256', $sharedSecret, $authSecret, true);
        $keyInfo = "WebPush: info\x00" . $uaPublic . $asPublic;
        $ikm = substr(hash_hmac('sha256', $keyInfo . "\x01", $prkKey, true), 0, 32);

        // RFC 8188 aes128gcm encryption
        $salt = random_bytes(16);
        $prk = hash_hmac('sha256', $ikm, $salt, true);
        $cek = substr(hash_hmac('sha256', "Content-Encoding: aes128gcm\x00\x01", $prk, true), 0, 16);
        $nonce = substr(hash_hmac('sha256', "Content-Encoding: nonce\x00\x01", $prk, true), 0, 12);

        $tag = '';
        $ciphertext = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if ($ciphertext === false) {
            return null;
        }

        return $salt . pack('N', 4096) . chr(65) . $asPublic . $ciphertext . $tag;
    }

    protected function createVapidJwt(string $endpoint, string $privateKeyPem): ?string
    {
        $parts = parse_url($endpoint);
        if (empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }
        $aud = $parts['scheme'] . '://' . $parts['host'] . (!empty($parts['port']) ? ':' . $parts['port'] : '');

        $header = $this->b64url(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $claims = $this->b64url(json_encode([
            'aud' => $aud,
            'exp' => time() + 43200,
            'sub' => 'mailto:admin@ptmsn.co.id',
        ]));

        $signingInput = $header . '.' . $claims;
        $privKey = openssl_pkey_get_private($privateKeyPem);
        if (!$privKey) {
            return null;
        }

        $derSig = '';
        if (!openssl_sign($signingInput, $derSig, $privKey, OPENSSL_ALGO_SHA256)) {
            return null;
        }

        $rawSig = $this->derToRawSignature($derSig);
        if ($rawSig === null) {
            return null;
        }

        return $signingInput . '.' . $this->b64url($rawSig);
    }

    protected function derToRawSignature(string $der): ?string
    {
        $pos = 0;
        if (ord($der[$pos++]) !== 0x30) return null;
        $len = ord($der[$pos++]);
        if ($len & 0x80) {
            $pos += ($len & 0x7f);
        }
        if (ord($der[$pos++]) !== 0x02) return null;
        $rLen = ord($der[$pos++]);
        $r = substr($der, $pos, $rLen);
        $pos += $rLen;

        if (ord($der[$pos++]) !== 0x02) return null;
        $sLen = ord($der[$pos++]);
        $s = substr($der, $pos, $sLen);

        $r = str_pad(ltrim($r, "\x00"), 32, "\x00", STR_PAD_LEFT);
        $s = str_pad(ltrim($s, "\x00"), 32, "\x00", STR_PAD_LEFT);

        return substr($r, -32) . substr($s, -32);
    }

    protected function createEcKey()
    {
        $cfg = array_merge(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC], $this->opensslConfig());
        return openssl_pkey_new($cfg);
    }

    protected function opensslConfig(): array
    {
        if (PHP_OS_FAMILY === 'Windows' && file_exists('C:/xampp/apache/conf/openssl.cnf')) {
            return ['config' => 'C:/xampp/apache/conf/openssl.cnf'];
        }
        return [];
    }

    protected function b64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    protected function b64urlDecode(string $data): string
    {
        $rem = strlen($data) % 4;
        if ($rem) {
            $data .= str_repeat('=', 4 - $rem);
        }
        return base64_decode(strtr($data, '-_', '+/')) ?: '';
    }
}
