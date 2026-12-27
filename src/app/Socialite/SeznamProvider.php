<?php

namespace App\Socialite;

use GuzzleHttp\RequestOptions;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User;

class SeznamProvider extends AbstractProvider
{
    protected $scopes = ['identity'];

    protected function getAuthUrl($state)
    {
        return $this->buildAuthUrlFromBase('https://login.seznam.cz/api/v1/oauth/auth', $state);
    }

    protected function getTokenUrl()
    {
        return 'https://login.seznam.cz/api/v1/oauth/token';
    }

    protected function getUserByToken($token)
    {
        $response = $this->getHttpClient()->get('https://login.seznam.cz/api/v1/user', [
            RequestOptions::HEADERS => [
                'Accept' => 'application/json',
                'Authorization' => 'Bearer ' . $token,
            ],
        ]);

        return json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }

    protected function mapUserToObject(array $user)
    {
        return (new User)->setRaw($user)->map([
            'id' => $user['oauth_user_id'] ?? null,
            'name' => trim(($user['firstname'] ?? '') . ' ' . ($user['lastname'] ?? '')),
            'email' => $user['email'] ?? null,
        ]);
    }
}
