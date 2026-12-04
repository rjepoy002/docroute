<?php

namespace App\Support;

class DocumentDescriptionLinks
{
    public static function from(?string $description): array
    {
        preg_match_all('~(?<![\w:/])https?://[^\s<>"\x27\x60]+~iu', $description ?? '', $matches);
        $links = [];
        foreach ($matches[0] ?? [] as $candidate) {
            $url = rtrim($candidate, '.,;:!?');
            foreach ([')' => '(', ']' => '[', '}' => '{'] as $close => $open) {
                while (str_ends_with($url, $close) && substr_count($url, $close) > substr_count($url, $open)) {
                    $url = substr($url, 0, -1);
                }
            }

            if (str_contains($url, '\\') || ! filter_var($url, FILTER_VALIDATE_URL)) {
                continue;
            }
            $parts = parse_url($url);
            if (! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || empty($parts['host'])
                || isset($parts['user']) || isset($parts['pass'])) {
                continue;
            }

            $host = strtolower($parts['host']);
            $links[$url] = [
                'url' => $url,
                'host' => $host,
                'label' => match ($host) {
                    'drive.google.com' => 'Google Drive link',
                    'docs.google.com' => 'Google document link',
                    'onedrive.live.com', '1drv.ms' => 'OneDrive link',
                    default => 'External document link',
                },
            ];
        }

        return array_values($links);
    }
}
