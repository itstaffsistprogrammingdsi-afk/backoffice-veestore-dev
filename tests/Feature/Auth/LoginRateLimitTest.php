<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class LoginRateLimitTest extends TestCase
{
    use DatabaseTransactions;

    public function test_login_is_throttled_after_repeated_failed_attempts(): void
    {
        $server = ['REMOTE_ADDR' => '198.51.100.'.random_int(10, 200)];
        $login = 'rate-limit-'.Str::lower(Str::random(8)).'@example.test';

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->withServerVariables($server)
                ->post(route('login.attempt'), [
                    'login' => $login,
                    'password' => 'wrong-password',
                ])
                ->assertRedirect();
        }

        $this->withServerVariables($server)
            ->post(route('login.attempt'), [
                'login' => $login,
                'password' => 'wrong-password',
            ])
            ->assertStatus(429);
    }
}
