<?php

declare(strict_types=1);

namespace MeroTask\Support;

require_once __DIR__ . '/Api.php';

final class Auth
{
    public function __construct(private readonly SupabaseHttpClient $client) {}

    public function submit(array $input, bool $register): array
    {
        $email = is_string($input['email'] ?? null) ? trim($input['email']) : '';
        $password = is_string($input['password'] ?? null) ? $input['password'] : '';
        $name = is_string($input['full_name'] ?? null) ? trim($input['full_name']) : '';
        $errors = [];
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) $errors['email'] = 'Enter a valid email address.';
        if ($password === '' || strlen($password) > 1024 || ($register && strlen($password) < 8)) $errors['password'] = 'Enter a password' . ($register ? ' of at least 8 characters.' : '.');
        if ($register && ($name === '' || strlen($name) > 120)) $errors['full_name'] = 'Enter a name of at most 120 bytes.';
        if ($register && ($input['password_confirmation'] ?? null) !== $password) $errors['password_confirmation'] = 'Passwords do not match.';
        if ($errors) throw ApiException::validation($errors);
        try {
            $body = ['email' => $email, 'password' => $password];
            if ($register) $body['data'] = ['full_name' => $name];
            $response = $this->client->request('POST', $register ? '/auth/v1/signup' : '/auth/v1/token', $body,
                query: $register ? [] : ['grant_type' => 'password']);
            $data = $response->data;
            if (!is_array($data)) throw new SupabaseException('INVALID_RESPONSE');
            if (isset($data['access_token'], $data['refresh_token']) && is_string($data['access_token']) && is_string($data['refresh_token'])) {
                ApiSecurity::establishSession($this->client, $data['access_token'], $data['refresh_token']);
                return ['authenticated' => true, 'redirect' => app_url('index.php?page=dashboard')];
            }
            if ($register && Uuid::isValid($data['id'] ?? null)) return ['authenticated' => false, 'confirmation_required' => true];
            throw new SupabaseException('INVALID_RESPONSE');
        } catch (SupabaseException $error) {
            if ($error->httpStatus === 429) throw new ApiException('Too many attempts. Please try again later.', 'AUTH_RATE_LIMITED', 429);
            if (in_array($error->httpStatus, [400, 401, 403, 422], true)) {
                throw new ApiException($register ? 'Registration could not be completed. Check your details or try signing in.' : 'Unable to sign in. Check your email and password, and confirm your email if required.', 'AUTH_REJECTED', 422);
            }
            throw new ApiException('Account service is temporarily unavailable. Please try again.', 'AUTH_UNAVAILABLE', 503);
        }
    }

    public function logout(): array
    {
        SessionSecurity::start();
        $tokens = $_SESSION['_merotask_tokens'] ?? null;
        $revoked = true;
        try {
            if ($tokens instanceof SessionTokens) $this->client->request('POST', '/auth/v1/logout', accessToken: $tokens->accessToken(), query: ['scope' => 'local']);
        } catch (SupabaseException $error) {
            $revoked = in_array($error->httpStatus, [401, 403, 404], true);
        } finally {
            SessionSecurity::invalidate();
        }
        return ['redirect' => app_url('index.php?page=login'), 'remote_revoked' => $revoked];
    }
}
