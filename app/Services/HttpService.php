<?php

namespace App\Services;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Support\Facades\Log;

class HttpService
{
    protected $client;
    protected $allowedDomains = ['internal.finance', 'newsapi.org'];
    protected $allowedProtocols = ['http', 'https'];
    protected $refererHeader;

    protected $allowedPaths = [
        'internal.finance' => ['/user-data.php'],
        'newsapi.org' => ['/v2/top-headlines'],
    ];

    public function __construct()
    {
        $this->refererHeader = config('app.url');
        $this->client = new Client([
            'allow_redirects' => false,
            'timeout' => 5,
        ]);
    }

    public function getRequest($url)
    {
        $parsedUrl = parse_url($url);

        if (!isset($parsedUrl['scheme']) || !in_array($parsedUrl['scheme'], $this->allowedProtocols)) {
            Log::warning('SSRF attempt: blocked protocol', ['url' => $url]);
            return 'Protocol not allowed';
        }

        if (!isset($parsedUrl['host']) || !in_array($parsedUrl['host'], $this->allowedDomains)) {
            Log::warning('SSRF attempt: blocked domain', ['url' => $url]);
            return 'Domain not allowed';
        }

        $host = $parsedUrl['host'];
        $path = $parsedUrl['path'] ?? '/';

        if (isset($this->allowedPaths[$host])) {
            $pathAllowed = false;
            foreach ($this->allowedPaths[$host] as $allowedPath) {
                if (str_starts_with($path, $allowedPath)) {
                    $pathAllowed = true;
                    break;
                }
            }
            if (!$pathAllowed) {
                Log::warning('SSRF attempt: blocked path', ['url' => $url, 'path' => $path]);
                return 'Path not allowed';
            }
        }

        if (isset($parsedUrl['port']) && !in_array($parsedUrl['port'], [80, 443, 8001])) {
            Log::warning('SSRF attempt: blocked port', ['url' => $url]);
            return 'Port not allowed';
        }

        $options['headers'] = ['Referer' => $this->refererHeader];

        try {
            $response = $this->client->request('GET', $url, $options);
            return $response->getBody()->getContents();
        } catch (RequestException $e) {
            Log::error('HTTP request failed', ['url' => $url, 'error' => $e->getMessage()]);
            return 'Something went wrong: ' . $e->getMessage();
        }
    }
}
