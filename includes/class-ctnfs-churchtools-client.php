<?php

if (! defined('ABSPATH')) {
    exit;
}

final class CTNFS_ChurchTools_Client
{
    private string $base_url;
    private string $login_token;

    public function __construct(?string $base_url = null, ?string $login_token = null)
    {
        $settings = wp_parse_args(get_option(CTNFS_OPTION_KEY, []), [
            'churchtools_url' => '',
            'login_token'     => '',
        ]);

        $this->base_url = $this->normalize_base_url((string) ($base_url ?? $settings['churchtools_url']));
        $this->login_token = trim((string) ($login_token ?? $settings['login_token']));
    }

    public function is_configured(): bool
    {
        return $this->base_url !== '' && $this->login_token !== '';
    }

    public function get_post_groups(): array
    {
        $response = $this->request('GET', '/post/groups');

        return is_array($response['data'] ?? null) ? $response['data'] : [];
    }

    public function create_post(array $payload): array
    {
        $response = $this->request('POST', '/posts', $payload);

        return is_array($response['data'] ?? null) ? $response['data'] : [];
    }

    public function update_post(int $post_id, array $payload): array
    {
        $response = $this->request('PATCH', '/posts/' . $post_id, $payload);

        return is_array($response['data'] ?? null) ? $response['data'] : [];
    }

    public function upload_unknown_file(string $file_path, string $filename): array
    {
        return $this->upload_file('unknown', 'app-upload', $file_path, $filename);
    }

    private function request(string $method, string $path, ?array $body = null): array
    {
        if (! $this->is_configured()) {
            throw new RuntimeException('ChurchTools URL oder Login-Token fehlt.');
        }

        $args = [
            'method'  => strtoupper($method),
            'timeout' => 30,
            'headers' => [
                'Accept'       => 'application/json',
                'Content-Type' => 'application/json',
            ],
        ];

        $args['headers'] = array_merge($args['headers'], $this->build_auth_headers());

        if ($body !== null) {
            $args['body'] = wp_json_encode($body);
        }

        $response = wp_remote_request($this->base_url . '/api' . $path, $args);

        if (is_wp_error($response)) {
            throw new RuntimeException($response->get_error_message());
        }

        $status_code = (int) wp_remote_retrieve_response_code($response);
        $decoded = json_decode((string) wp_remote_retrieve_body($response), true);

        if ($status_code < 200 || $status_code >= 300) {
            throw new RuntimeException($this->build_error_message($decoded, $status_code));
        }

        if (! is_array($decoded)) {
            throw new RuntimeException('ChurchTools hat keine gueltige JSON-Antwort geliefert.');
        }

        return $decoded;
    }

    private function upload_file(string $domain_type, string $domain_identifier, string $file_path, string $filename): array
    {
        if (! function_exists('curl_init')) {
            throw new RuntimeException('cURL ist fuer Datei-Uploads in PHP nicht verfuegbar.');
        }

        $url = $this->base_url . '/api/files/' . rawurlencode($domain_type) . '/' . rawurlencode($domain_identifier);
        $mime = wp_check_filetype($filename)['type'] ?: 'application/octet-stream';

        $handle = curl_init($url);
        if ($handle === false) {
            throw new RuntimeException('cURL konnte nicht initialisiert werden.');
        }

        $payload = [
            'files[]'    => new CURLFile($file_path, $mime, $filename),
            'max_width'  => '2400',
            'max_height' => '2400',
        ];

        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => $this->build_curl_headers([
                'Accept' => 'application/json',
            ]),
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_TIMEOUT        => 60,
        ]);

        $raw_body = curl_exec($handle);
        $status_code = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $curl_error = curl_error($handle);
        curl_close($handle);

        if ($raw_body === false || $curl_error !== '') {
            throw new RuntimeException($curl_error !== '' ? $curl_error : 'Unbekannter Upload-Fehler.');
        }

        $decoded = json_decode($raw_body, true);

        if ($status_code < 200 || $status_code >= 300) {
            throw new RuntimeException($this->build_error_message($decoded, $status_code));
        }

        if (! is_array($decoded)) {
            throw new RuntimeException('ChurchTools hat keine gueltige JSON-Antwort fuer den Upload geliefert.');
        }

        if (array_is_list($decoded)) {
            return ['data' => $decoded];
        }

        return $decoded;
    }

    private function build_auth_headers(): array
    {
        return [
            // Documented auth method according to ChurchTools Academy.
            'Authorization' => 'Login ' . $this->login_token,
            // Keep legacy compatibility for instances/plugins expecting this header.
            'Login-Token'   => $this->login_token,
        ];
    }

    private function build_curl_headers(array $headers): array
    {
        $headers = array_merge($headers, $this->build_auth_headers());
        $result = [];

        foreach ($headers as $key => $value) {
            $result[] = $key . ': ' . $value;
        }

        return $result;
    }

    private function normalize_base_url(string $base_url): string
    {
        $base_url = trim($base_url);
        $base_url = rtrim($base_url, '/');

        if (str_ends_with($base_url, '/api')) {
            $base_url = substr($base_url, 0, -4);
        }

        return rtrim($base_url, '/');
    }

    private function build_error_message($decoded, int $status_code): string
    {
        if (is_array($decoded)) {
            if (! empty($decoded['translatedMessage']) && is_string($decoded['translatedMessage'])) {
                return $decoded['translatedMessage'];
            }

            if (! empty($decoded['message']) && is_string($decoded['message'])) {
                return $decoded['message'];
            }

            if (! empty($decoded['errors']) && is_array($decoded['errors'])) {
                $messages = [];
                foreach ($decoded['errors'] as $error) {
                    $field = isset($error['fieldId']) ? (string) $error['fieldId'] : 'field';
                    $message = isset($error['message']) ? (string) $error['message'] : 'unknown error';
                    $messages[] = $field . ': ' . $message;
                }

                if ($messages !== []) {
                    return implode('; ', $messages);
                }
            }
        }

        return 'ChurchTools API-Fehler (' . $status_code . ').';
    }
}
