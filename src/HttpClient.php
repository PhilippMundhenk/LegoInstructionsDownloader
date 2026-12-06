<?php

declare(strict_types=1);

namespace Studstash;

/** HTTP over the curl extension: single pages and parallel file downloads, http and https only. */
class HttpClient
{
    public function __construct(
        private readonly int $timeout = 30,
        private readonly int $retries = 2,
        private readonly int $parallel = 4,
        private readonly string $userAgent = 'Studstash (+' . Config::PROJECT_URL . ')',
    ) {
    }

    /** @return array{status: int, body: string, error: string} status 0 when no response came */
    public function get(string $url): array
    {
        $result = ['status' => 0, 'body' => '', 'error' => 'not tried'];
        for ($try = 0; $try <= $this->retries; $try++) {
            $ch = $this->handle($url);
            $body = curl_exec($ch);
            $result = [
                'status' => (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE),
                'body' => is_string($body) ? $body : '',
                'error' => curl_error($ch),
            ];
            curl_close($ch);
            if ($result['status'] !== 0 && $result['status'] < 500) {
                break;
            }
        }
        return $result;
    }

    /**
     * Downloads every URL to its file, $parallel at a time. A file appears only when complete.
     *
     * @param array<string, string> $targets URL => file
     * @return array<string, ?string> URL => null on success, else the error
     */
    public function downloadAll(array $targets): array
    {
        $results = [];
        $pending = $targets;
        for ($try = 0; $try <= $this->retries && $pending !== []; $try++) {
            foreach (array_chunk($pending, $this->parallel, true) as $chunk) {
                $results = array_merge($results, $this->batch($chunk));
            }
            $pending = array_filter($targets, fn (string $url): bool => $results[$url] !== null, ARRAY_FILTER_USE_KEY);
        }
        return $results;
    }

    /** @param array<string, string> $chunk @return array<string, ?string> */
    private function batch(array $chunk): array
    {
        $multi = curl_multi_init();
        $jobs = [];
        foreach ($chunk as $url => $file) {
            $part = $file . '.part';
            $fh = @fopen($part, 'wb');
            if ($fh === false) {
                $jobs[$url] = [null, null, $part, $file];
                continue;
            }
            $ch = $this->handle($url);
            curl_setopt($ch, CURLOPT_FILE, $fh);
            curl_multi_add_handle($multi, $ch);
            $jobs[$url] = [$ch, $fh, $part, $file];
        }
        do {
            $status = curl_multi_exec($multi, $running);
            if ($running > 0) {
                curl_multi_select($multi, 1.0);
            }
        } while ($running > 0 && $status === CURLM_OK);
        $results = [];
        foreach ($jobs as $url => [$ch, $fh, $part, $file]) {
            if ($ch === null) {
                $results[$url] = "cannot write $part";
                continue;
            }
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $error = curl_error($ch);
            curl_multi_remove_handle($multi, $ch);
            curl_close($ch);
            fclose($fh);
            if ($code === 200 && $error === '' && @rename($part, $file)) {
                $results[$url] = null;
            } else {
                @unlink($part);
                $results[$url] = $error !== '' ? $error : "HTTP $code";
            }
        }
        curl_multi_close($multi);
        return $results;
    }

    /** @return \CurlHandle */
    private function handle(string $url)
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => $this->timeout,
            CURLOPT_TIMEOUT => $this->timeout * 10,
            CURLOPT_USERAGENT => $this->userAgent,
        ]);
        return $ch;
    }
}
