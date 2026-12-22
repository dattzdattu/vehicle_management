<?php
// Minimal JWT (HS256) in plain procedural PHP

function base64url_encode($data)
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function base64url_decode($data)
{
    $padding = strlen($data) % 4;
    if ($padding) {
        $data .= str_repeat('=', 4 - $padding);
    }
    return base64_decode(strtr($data, '-_', '+/'), true);
}

function jwt_check_secret()
{
    if (!defined('JWT_SECRET') || strlen(JWT_SECRET) < 32 || strpos(JWT_SECRET, '__JWT') === 0) {
        error_log('JWT_SECRET is missing or too short');
        json_response(500, array('success' => false, 'message' => 'Server security is not configured'));
    }
}

function jwt_encode($payload)
{
    jwt_check_secret();
    $token_header = base64url_encode(json_encode(array('alg' => 'HS256', 'typ' => 'JWT')));
    $payload_part   = base64url_encode(json_encode($payload));
    $signature    = base64url_encode(hash_hmac('sha256', $token_header . '.' . $payload_part, JWT_SECRET, true));
    return $token_header . '.' . $payload_part . '.' . $signature;
}

// Returns the payload array, or null with $error set to 'malformed', 'invalid' or 'expired'
function jwt_decode($token, &$error)
{
    jwt_check_secret();
    $error = 'malformed';

    $token_parts = explode('.', $token);
    if (count($token_parts) !== 3) {
        return null;
    }
    list($header_part, $payload_part, $signature_part) = $token_parts;

    $token_header  = json_decode((string)base64url_decode($header_part), true);
    $payload = json_decode((string)base64url_decode($payload_part), true);
    $signature     = base64url_decode($signature_part);
    if (!is_array($token_header) || !is_array($payload) || $signature === false) {
        return null;
    }

    $error = 'invalid';

    // Accept HS256 only (blocks "alg: none" and algorithm-swap attacks)
    if (!isset($token_header['alg']) || $token_header['alg'] !== 'HS256') {
        return null;
    }

    $expected_signature = hash_hmac('sha256', $header_part . '.' . $payload_part, JWT_SECRET, true);
    if (!hash_equals($expected_signature, $signature)) {
        return null;
    }

    $now = time();
    if (!isset($payload['exp']) || !is_numeric($payload['exp'])) {
        return null;
    }
    if ($payload['exp'] <= $now) {
        $error = 'expired';
        return null;
    }
    if (isset($payload['nbf']) && is_numeric($payload['nbf']) && $payload['nbf'] > $now + 30) {
        return null;
    }
    if (!isset($payload['iss']) || $payload['iss'] !== JWT_ISSUER) {
        return null;
    }
    if (!isset($payload['aud']) || $payload['aud'] !== JWT_AUDIENCE) {
        return null;
    }
    if (!isset($payload['sub']) || !is_numeric($payload['sub'])) {
        return null;
    }

    $error = '';
    return $payload;
}
