<?php

namespace App\Services;

class ProductImageFetcher
{
    private array $blockedHosts = [
        'duckduckgo.com', 'encrypted-tbn', 'logos', 'favicons', 'icons8', 'placeholder',
        'wikimedia.org/wiki', 'adsttc', 'doubleclick', 'google.com/url', 'pixel',
    ];

    public function fetchByName(string $name): ?string
    {
        return $this->duckDuckGo($name);
    }

    public function fetchByBarcode(string $barcode, string $name): ?string
    {
        return $this->duckDuckGo($name);
    }

    private function duckDuckGo(string $query): ?string
    {
        $query = urlencode($query);
        $ua = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36';

        try {
            $ctx = stream_context_create(['http' => ['timeout' => 8, 'method' => 'GET', 'header' => "User-Agent: $ua\r\n"]]);
            $page = @file_get_contents("https://duckduckgo.com/?q=$query&iax=images&ia=images", false, $ctx);
            if (!$page || !preg_match('/vqd="([^"]+)"/', $page, $m)) return null;

            $vqd = $m[1];
            $ctx = stream_context_create(['http' => [
                'timeout' => 10, 'method' => 'GET',
                'header' => "User-Agent: $ua\r\nReferer: https://duckduckgo.com/\r\n",
            ]]);
            $resp = @file_get_contents("https://duckduckgo.com/i.js?q=$query&o=json&vqd=$vqd", false, $ctx);
            if (!$resp) return null;

            $data = json_decode($resp);
            if (!$data || empty($data->results)) return null;

            foreach ($data->results as $r) {
                $img = $r->image ?? null;
                if (!$img || !str_starts_with($img, 'http')) continue;
                $host = strtolower(parse_url($img, PHP_URL_HOST) ?? '');
                $blocked = false;
                foreach ($this->blockedHosts as $b) {
                    if (str_contains($host, $b) || str_contains($img, $b)) { $blocked = true; break; }
                }
                if ($blocked) continue;
                return $img;
            }
        } catch (\Exception $e) {}

        return null;
    }
}
