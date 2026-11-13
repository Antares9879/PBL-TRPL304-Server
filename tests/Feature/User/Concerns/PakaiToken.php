<?php

namespace Tests\Feature\User\Concerns;

use App\Models\User;

/**
 * Tes Modul 8 memakai token Sanctum NYATA (bukan Sanctum::actingAs) karena yang diuji adalah pencabutan token.
 * Guard di-reset tiap panggilan agar user hasil panggilan sebelumnya tidak ter-cache; header dikirim per-panggilan
 * (bukan withHeaders) supaya tidak menempel ke panggilan berikutnya.
 */
trait PakaiToken
{
    protected function tokenUntuk(User $user): string
    {
        return $user->createToken('uji')->plainTextToken;
    }

    protected function panggil(?string $token, string $metode, string $uri, array $data = [])
    {
        $this->app['auth']->forgetGuards();

        return $this->json($metode, $uri, $data, $token === null ? [] : ['Authorization' => 'Bearer '.$token]);
    }
}
