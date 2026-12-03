<?php

namespace ROBSCORS\Tools\Search;

use ROBSCORS\Tools\ToolInterface;

/**
 * Web Search Tool
 * Memungkinkan Reta AI melakukan pencarian informasi real-time dari internet (Tavily API / DuckDuckGo).
 */
class WebSearchTool implements ToolInterface
{
    private ?string $tavilyApiKey;

    public function __construct(?string $tavilyApiKey = null)
    {
        $this->tavilyApiKey = $tavilyApiKey ?: (getenv('TAVILY_API_KEY') ?: null);
    }

    public function getName(): string
    {
        return 'web_search';
    }

    public function getDescription(): string
    {
        return 'Cari informasi terbaru, berita, harga, fakta, atau data dari internet secara real-time.';
    }

    public function getParametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'query' => [
                    'type' => 'string',
                    'description' => 'Kata kunci pencarian yang spesifik dalam bahasa Indonesia atau Inggris',
                ],
            ],
            'required' => ['query'],
        ];
    }

    public function execute(array $params): array
    {
        $query = trim($params['query'] ?? '');
        if (empty($query)) {
            return [
                'success' => false,
                'result' => null,
                'error' => 'Query pencarian tidak boleh kosong.',
            ];
        }

        // 1. Coba Tavily API jika API Key tersedia
        if (!empty($this->tavilyApiKey)) {
            $tavilyResult = $this->searchTavily($query);
            if ($tavilyResult['success']) {
                return $tavilyResult;
            }
        }

        // 2. Fallback ke DuckDuckGo Search API
        return $this->searchDuckDuckGo($query);
    }

    private function searchTavily(string $query): array
    {
        $url = 'https://api.tavily.com/search';
        $payload = [
            'api_key' => $this->tavilyApiKey,
            'query' => $query,
            'search_depth' => 'basic',
            'max_results' => 4,
        ];

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode === 200 && $response) {
            $data = json_decode($response, true);
            if (isset($data['results']) && is_array($data['results'])) {
                $snippets = [];
                foreach ($data['results'] as $item) {
                    $snippets[] = sprintf("- [%s](%s): %s", $item['title'] ?? 'Link', $item['url'] ?? '', $item['content'] ?? '');
                }
                return [
                    'success' => true,
                    'result' => [
                        'source' => 'Tavily Search',
                        'query' => $query,
                        'snippets' => implode("\n", $snippets),
                    ],
                    'error' => null,
                ];
            }
        }

        return ['success' => false];
    }

    private function searchDuckDuckGo(string $query): array
    {
        $url = 'https://html.duckduckgo.com/html/?q=' . urlencode($query);

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36');
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);

        $html = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode === 200 && $html) {
            // Simple DOM Parsing for DuckDuckGo snippets
            preg_match_all('/<a class="result__snippet[^"]*"[^>]*>(.*?)<\/a>/s', $html, $matches);
            if (!empty($matches[1])) {
                $cleanSnippets = [];
                foreach (array_slice($matches[1], 0, 4) as $raw) {
                    $cleanSnippets[] = "- " . trim(strip_tags($raw));
                }
                return [
                    'success' => true,
                    'result' => [
                        'source' => 'DuckDuckGo Search',
                        'query' => $query,
                        'snippets' => implode("\n", $cleanSnippets),
                    ],
                    'error' => null,
                ];
            }
        }

        return [
            'success' => true,
            'result' => [
                'source' => 'Web Search',
                'query' => $query,
                'snippets' => "Hasil pencarian tidak ditemukan untuk: '{$query}'.",
            ],
            'error' => null,
        ];
    }
}
