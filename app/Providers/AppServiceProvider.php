<?php

namespace App\Providers;

use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        error_reporting(E_ALL & ~E_NOTICE & ~E_USER_NOTICE);

        if ($this->app->environment('production') || str_starts_with((string) config('app.url'), 'https://')) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        \Illuminate\Pagination\Paginator::useTailwind();

        View::composer('layouts.app', function ($view) {
            try {
                $olts = Cache::remember('global_sidebar_olts_array_v2', 600, function () {
                    if (Schema::connection('gomsn')->hasTable('olts')) {
                        return DB::connection('gomsn')->table('olts')
                            ->select('id as olt_id', 'nama_olt')
                            ->where('is_active', true)
                            ->orderBy('id', 'asc')
                            ->get()
                            ->map(function ($item) {
                                return [
                                    'olt_id' => $item->olt_id ?? null,
                                    'nama_olt' => $item->nama_olt ?? ('OLT ' . ($item->olt_id ?? ''))
                                ];
                            })
                            ->toArray();
                    }
                    return [];
                });
                $sidebarOlts = collect($olts);
            } catch (\Throwable $e) {
                $sidebarOlts = collect();
            }
            $view->with('sidebarOlts', $sidebarOlts);
        });

        Auth::provider('legacy_eloquent', function ($app, array $config) {
            return new class($app['hash'], $config['model']) extends EloquentUserProvider {
                /**
                 * Retrieve a user by the given credentials (supports username with or without @ptmsn.co.id domain).
                 */
                public function retrieveByCredentials(array $credentials)
                {
                    $credentials = array_filter(
                        $credentials,
                        fn ($key) => ! str_contains($key, 'password'),
                        ARRAY_FILTER_USE_KEY
                    );

                    if (empty($credentials)) {
                        return null;
                    }

                    $query = $this->newModelQuery();

                    if (isset($credentials['username'])) {
                        $inputUser = trim($credentials['username']);
                        $shortUser = str_contains($inputUser, '@') ? explode('@', $inputUser)[0] : $inputUser;
                        $fullUser = str_contains($inputUser, '@') ? $inputUser : $inputUser . '@ptmsn.co.id';

                        $query->where(function ($q) use ($inputUser, $shortUser, $fullUser) {
                            $q->where('username', $inputUser)
                              ->orWhere('username', $shortUser)
                              ->orWhere('username', $fullUser);
                        });
                    } else {
                        foreach ($credentials as $key => $value) {
                            $query->where($key, $value);
                        }
                    }

                    return $query->first();
                }

                /**
                 * Validate a user against the given credentials.
                 */
                public function validateCredentials(Authenticatable $user, array $credentials)
                {
                    if (empty($credentials['password'])) {
                        return false;
                    }

                    $plain = $credentials['password'];
                    $hash = $user->getAuthPassword();

                    // 1. Check MD5 hash (used in legacy tb_pengguna)
                    if (md5($plain) === $hash) {
                        return true;
                    }

                    // 2. Check Laravel Hash (Bcrypt / Argon2)
                    if ($this->hasher->check($plain, $hash)) {
                        return true;
                    }

                    // 3. Check plain text match if any
                    return $plain === $hash;
                }
            };
        });
    }
}
