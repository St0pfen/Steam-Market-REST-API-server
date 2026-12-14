<?php
declare(strict_types=1);

namespace App\Services;

use SteamApi\SteamApi;
use App\Helpers\SteamWebApiHelper;

/**
 * SteamShopService
 *
 * Provides services related to Steam shop functionalities such as
 * searching for apps, retrieving app details, and more.
 * * This service interacts with the Steam Store API to fetch application
 * information based on user queries.
 * 
 * @package stopfen/steam-rest-api-php
 * @author @St0pfen
 * @version 1.0.0
 */
class SteamShopService
{
    /**
     * Steam API client instance
     * @var SteamApi
     */
    private SteamApi $steamApi;
    
    /**
     * @var LoggerService|null
     */
    private ?LoggerService $logger;

    /**
     * Timeout in seconds for outgoing Store API requests
     */
    private int $timeout;

    /**
     * User agent sent with outgoing Store API requests
     */
    private string $userAgent;
    
    /**
     * SteamMarketService constructor
     * 
     * Initializes the Steam API client with optional API key
     * and sets up logging if provided.
     *
     * @param LoggerService|null $logger Optional logger for API call tracking
     * @param SteamWebApiHelper|null $webApi Optional HTTP helper supplying the
     *        timeout and user agent used for raw Store API calls
     */
    public function __construct(?LoggerService $logger = null, ?SteamWebApiHelper $webApi = null)
    {
        $apiKey = $_ENV['STEAM_API_KEY'] ?? null;
        
        if ($apiKey) {
            $this->steamApi = new SteamApi($apiKey);
        } else {
            // Without API key (limited functionality)
            $this->steamApi = new SteamApi();
        }
        $this->logger = $logger;
        $webApi ??= new SteamWebApiHelper();
        $this->timeout = $webApi->getTimeout();
        $this->userAgent = $webApi->getUserAgent();
    }

    /**
     * Fetch a URL over HTTP with an explicit timeout, user agent and
     * suppressed warnings.
     *
     * A bare file_get_contents() falls back to default_socket_timeout and
     * emits E_WARNING on failure, which — with display_errors enabled —
     * prepends provider warnings to the JSON body and makes the response
     * unparseable. This seam keeps transport failures a handled outcome and
     * lets tests substitute the transport.
     *
     * @param string $url Absolute URL to fetch
     * @return string|false Response body, or false on transport error
     */
    protected function httpGet(string $url): string|false
    {
        $context = stream_context_create([
            'http' => [
                'timeout' => $this->timeout,
                'user_agent' => $this->userAgent,
                'method' => 'GET',
                'ignore_errors' => false,
            ],
        ]);

        return @file_get_contents($url, false, $context);
    }

    
    /**
     * Find Steam application by name
     * 
     * Searches for Steam applications matching the provided name
     * and returns relevant app IDs and information.
     *
     * @param string $appName Name of the Steam application to search for
     * @return array Search results with matching applications and metadata
     * @throws \Exception When API call fails or returns invalid data
     */
    public function findAppByName(string $appName): array
    {
        try {
            if ($this->logger) {
                $this->logger->log('info', "Searching for app: {$appName}");
            }

            // Use Steam Store API for app search
            $searchUrl = "https://store.steampowered.com/api/storesearch/?term=" . urlencode($appName) . "&l=english&cc=US";

            $response = $this->httpGet($searchUrl);

            if ($response === false) {
                $this->logger?->warning('Steam Store search unreachable', ['url' => $searchUrl]);

                return [
                    'error' => 'Steam Store API unreachable',
                    'error_type' => 'upstream',
                    'apps' => [],
                    'search_term' => $appName,
                    'count' => 0,
                    'success' => false,
                    'timestamp' => date('Y-m-d H:i:s')
                ];
            }

            $data = json_decode($response, true);

            if (!is_array($data)) {
                $this->logger?->warning('Steam Store search returned a non-JSON body', ['url' => $searchUrl]);

                return [
                    'error' => 'Steam Store API returned an invalid response',
                    'error_type' => 'upstream',
                    'apps' => [],
                    'search_term' => $appName,
                    'count' => 0,
                    'success' => false,
                    'timestamp' => date('Y-m-d H:i:s')
                ];
            }

            $apps = [];
            if (isset($data['items'])) {
                foreach ($data['items'] as $item) {
                    if ($item['type'] === 'app') {
                        $apps[] = [
                            'id' => (int)$item['id'],
                            'name' => $item['name'],
                            'type' => $item['type'],
                            'tiny_image' => $item['tiny_image'] ?? null,
                            'price' => $item['price']['final'] ?? null
                        ];
                    }
                }
            }
            
            return [
                'apps' => $apps,
                'search_term' => $appName,
                'count' => count($apps),
                'success' => true,
                'timestamp' => date('Y-m-d H:i:s')
            ];
            
        } catch (\Exception $e) {
            if ($this->logger) {
                $this->logger->log('error', "Error finding app by name: " . $e->getMessage());
            }
            return [
                'error' => 'Steam Store request failed',
                'error_type' => 'upstream',
                'search_term' => $appName,
                'success' => false,
                'timestamp' => date('Y-m-d H:i:s')
            ];
        }
    }    

        
    /**
     * Get detailed Steam application information
     * 
     * Retrieves comprehensive information about a Steam application
     * including name, description, market support, and metadata.
     *
     * @param int $appId Steam application ID
     * @return array Detailed application information with success status
     * @throws \Exception When API call fails or returns invalid data
     */
    public function getAppDetails(int $appId): array
    {
        try {
            if ($this->logger) {
                $this->logger->log('info', "Fetching app details for: {$appId}");
            }

            // Steam Store API for app details
            $detailsUrl = "https://store.steampowered.com/api/appdetails?appids={$appId}&l=english";

            $response = $this->httpGet($detailsUrl);

            if ($response === false) {
                $this->logger?->warning('Steam Store app details unreachable', ['url' => $detailsUrl, 'app_id' => $appId]);

                return [
                    'error' => 'Steam Store API unreachable',
                    'error_type' => 'upstream',
                    'app_id' => $appId,
                    'success' => false,
                    'timestamp' => date('Y-m-d H:i:s')
                ];
            }

            $data = json_decode($response, true);

            if (!is_array($data)) {
                $this->logger?->warning('Steam Store app details returned a non-JSON body', ['url' => $detailsUrl, 'app_id' => $appId]);

                return [
                    'error' => 'Steam Store API returned an invalid response',
                    'error_type' => 'upstream',
                    'app_id' => $appId,
                    'success' => false,
                    'timestamp' => date('Y-m-d H:i:s')
                ];
            }
            
            if (isset($data[$appId]) && $data[$appId]['success']) {
                $appData = $data[$appId]['data'];
                
                return [
                    'app_id' => $appId,
                    'name' => $appData['name'],
                    'type' => $appData['type'] ?? 'game',
                    'is_free' => $appData['is_free'] ?? false,
                    'description' => $appData['short_description'] ?? '',
                    'developers' => $appData['developers'] ?? [],
                    'publishers' => $appData['publishers'] ?? [],
                    'categories' => array_map(fn($cat) => $cat['description'], $appData['categories'] ?? []),
                    'genres' => array_map(fn($genre) => $genre['description'], $appData['genres'] ?? []),
                    'header_image' => $appData['header_image'] ?? null,
                    'has_market' => $this->checkMarketSupport($appId),
                    'success' => true,
                    'timestamp' => date('Y-m-d H:i:s')
                ];
            }
            
            return [
                'error' => 'App not found or not available',
                'error_type' => 'not_found',
                'app_id' => $appId,
                'success' => false,
                'timestamp' => date('Y-m-d H:i:s')
            ];
            
        } catch (\Exception $e) {
            if ($this->logger) {
                $this->logger->log('error', "Error fetching app details: " . $e->getMessage());
            }
            return [
                'error' => 'Steam Store request failed',
                'error_type' => 'upstream',
                'app_id' => $appId,
                'success' => false,
                'timestamp' => date('Y-m-d H:i:s')
            ];
        }
    }

            /**
     * Check if a Steam application has Market support
     * 
     * Tests whether the specified application supports Steam Market
     * transactions by attempting a test API call.
     *
     * @param int $appId Steam application ID to check
     * @return bool True if the app supports Steam Market, false otherwise
     */
    private function checkMarketSupport(int $appId): bool
    {
        try {
            // Test with a simple market request
            $testUrl = "https://steamcommunity.com/market/search/render/?appid={$appId}&norender=1&count=1";
            $context = stream_context_create([
                'http' => [
                    'timeout' => 5,
                    'user_agent' => 'Mozilla/5.0 (compatible; Steam Market API)'
                ]
            ]);
            $response = @file_get_contents($testUrl, false, $context);
            
            if ($response) {
                $data = json_decode($response, true);
                return isset($data['total_count']) && $data['total_count'] > 0;
            }
            
            return false;
        } catch (\Exception $e) {
            return false;
        }
    }
}