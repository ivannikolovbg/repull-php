<?php
/**
 * PricingApi
 * PHP version 8.1
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 */

/**
 * Repull API
 *
 * The unified API for vacation rental tech. Connect Airbnb, Booking.com, Vrbo and more channels, plus 15 PMS platforms, through one REST API.  ## Designed for AI agents Every error response on this API includes machine-parseable fields so an LLM (Claude in MCP, Cursor, Cline, GPT, etc.) can self-recover without escalating to a human: - `error.code` — stable string identifier (e.g. `invalid_params`, `rate_limit_exceeded`) - `error.message` — human-readable cause - `error.fix` — exact recovery steps (e.g. \"Pass `check_in_after` as ISO 8601: `?check_in_after=2026-01-15`\") - `error.docs_url` — link to the canonical write-up at `https://repull.dev/docs/errors/{code}` - `error.request_id` — id to correlate with server-side logs - `error.field` / `error.value_received` / `error.valid_values` / `error.did_you_mean` — when the error is parameter-specific - `error.retry_after` — seconds to wait before retrying (rate-limit + transient upstream)  `Access-Control-Expose-Headers` lists `x-request-id` and the `X-RateLimit-*` family so browsers can read them on cross-origin responses.  ## Quick Start 1. Get an API key at https://repull.dev/dashboard 2. Connect a PMS: `POST /v1/connect/{provider}` 3. List properties: `GET /v1/properties` 4. Get reservations: `GET /v1/reservations`  ## Authentication All requests require a Bearer token: ``` Authorization: Bearer sk_live_YOUR_API_KEY ```  ## Request Correlation (X-Request-ID) Every response carries an `X-Request-ID` header, e.g. `X-Request-ID: req_01HXY...`. Include this id in support tickets and bug reports — we can trace the full request lifecycle (auth, rate limit, handler, downstream calls, log row) from a single id.  You may set the header on the inbound request to forward your own trace id; we will echo it back instead of generating a new one. Accepted format: `^[\\\\w.-]{1,128}$`.  The id is also embedded in error envelopes as `request_id` so server-side log diffs work even when the response headers are stripped by an intermediate proxy.  ## Rate Limits The public API enforces a per-API-key sliding-window rate limit on top of the per-tier monthly + daily-AI quotas.  **Default policy:** 600 requests per 60 seconds, per API key. Sliding window — there is no fixed-minute boundary you can burst across.  Every response includes:  | Header | Meaning | |---|---| | `X-RateLimit-Limit` | Requests permitted in the current window. | | `X-RateLimit-Remaining` | Requests left in the current window after this call. | | `X-RateLimit-Reset` | Unix epoch (seconds) when the next slot opens. | | `X-RateLimit-Policy` | Machine-readable policy descriptor, e.g. `600;w=60`. | | `Retry-After` | Seconds to wait before retrying. **Only present on 429 responses.** |  **On 429 (rate_limit_exceeded):** the response body matches the standard error envelope with `code: \"rate_limit_exceeded\"`, plus `limit`, `window_seconds`, `retry_after`, and `request_id` fields. SDKs MUST honor `Retry-After` and use exponential backoff with jitter on subsequent retries — never a tight loop.  Recommended backoff: ``` sleep_ms = (Retry-After * 1000) + random(0..250) ```  Monthly + daily-AI tier quotas (`free`, `starter`, `custom`) are enforced separately and also surface as 429s; they include `tier`, `scope`, `limit`, `used` and `resets_at` fields.  **The way past a request quota.** The monthly quota refusal (`429 rate_limit_exceeded` with `scope: \"monthly\"`), `402 credits_exhausted` and `429 daily_limit_exceeded` also carry `upgrade` (the cheapest plan that covers your usage: its exact monthly price for your listings, its request quotas and a `checkout_url` that opens checkout for that price; `plan: \"custom\"` with a `contact_email` when no self-serve plan covers it), `credits` (pay-as-you-go: `usd_per_1000_requests`, `top_up_url`, your `balance_usd`), `resets_at` and `projected_monthly_requests`. The per-minute 429 (`scope: \"per_api_key\"`) carries none of these: wait `Retry-After`.  **Monthly spend cap.** You can cap what you spend each month on requests beyond your plan (`PUT /v1/usage/spend-cap`, or Dashboard → Billing). Once the cap is reached, requests past the quota get **`402 spend_cap_reached`** (with `spend_cap_usd`, `spent_usd` and `resets_at`) until you raise or remove the cap, or the month resets. Usage, billing, Connect and webhook deliveries are never blocked. `GET /v1/usage/summary` reports it as `spendCap`.  **Billing required.** An account can be marked as needing a paid plan for how it uses Repull. While its plan is Free, or its paid plan has an unpaid invoice, its API requests get **`402 billing_required`** with `billing_url` (where to pay), and its webhook deliveries are paused, until the plan is paid; requests resume within a minute of payment and the held webhook events are delivered then. Billing (`GET`/`POST /v1/billing`), usage, health and read-only Connect calls keep working, and connections keep syncing meanwhile.  ## Plan listing limits Each plan includes a number of **active listings**:  | Tier | Active listings | |---|---| | `free` | 3 | | `starter` | no cap: 10 included, then billed per listing | | `custom` | no cap |  Going over the plan never blocks your API calls. Listings beyond the plan are **held back**: they stay connected and keep syncing, but they are not served: all their data (reservations, messages, calendar, transactions, payouts, reviews) is hidden until they are activated. A held-back listing answers `403 listing_inactive` with `reason: \"plan_limit\"`, and collection routes leave it out. Every JSON response then carries a `planNotice` and the `X-Repull-Listings-Held-Back` header, so you know there is more to see.  Choose which listings are active with `POST /v1/listings/status`. Upgrading at `https://repull.dev/dashboard/billing` lifts the cap but does not switch held-back listings on: you choose which to activate afterwards, with the same call or from the dashboard, and each one you switch on is billed from then.  Only a call that would itself take you over the plan is refused, with **`402 listings_limit_exceeded`**: activating listings (`PATCH /v1/listings/{id}` with `{ \"active\": true }`, `POST /v1/listings/status`) or creating one (`POST /v1/listings`). Nothing else changes. The envelope carries the tier, the limit, the active count and an upgrade link next to the standard `code` / `message` / `fix` / `docs_url` / `request_id`.  If an account has more active listings than its plan (for example after a downgrade), calls are still served and `planNotice` says so (code \"listings_over_plan\").  ## Imports in progress While a connected account is still being imported (right after connecting, a room mapping or a reconnect), every data read — reservations, conversations and messages, listings, calendar, transactions and payouts, reviews, guests, summaries — carries an `importNotice` saying which account, what is still importing and how far it is, and its `dataFreshness` says `reason: \"importing\"`. Lists and totals in those responses are not final. The notice disappears when the import completes (`account.import.completed`).  ## Failed payments If your plan's renewal payment fails, nothing is blocked: your API calls keep working while Stripe retries the card. Every successful JSON response then carries a `billingNotice` (code `payment_failed`) with the amount, when it failed, the next automatic retry (`nextRetryAt`) and `payUrl`, the invoice to pay. It disappears once the invoice is paid.
 *
 * The version of the OpenAPI document: 1.0.0
 * @generated Generated by: https://openapi-generator.tech
 * Generator version: 7.22.0
 */

/**
 * NOTE: This class is auto generated by OpenAPI Generator (https://openapi-generator.tech).
 * https://openapi-generator.tech
 * Do not edit the class manually.
 */

namespace Repull\Api;

use InvalidArgumentException;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\MultipartStream;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\RequestOptions;
use GuzzleHttp\Promise\PromiseInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Repull\ApiException;
use Repull\Configuration;
use Repull\HeaderSelector;
use Repull\FormDataProcessor;
use Repull\ObjectSerializer;

/**
 * PricingApi Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 */
class PricingApi
{
    /**
     * @var ClientInterface
     */
    protected ClientInterface $client;

    /**
     * @var Configuration
     */
    protected Configuration $config;

    /**
     * @var HeaderSelector
     */
    protected HeaderSelector $headerSelector;

    /**
     * @var int Host index
     */
    protected int $hostIndex;

    /** @var string[] $contentTypes **/
    public const contentTypes = [
        'applyListingPricing' => [
            'application/json',
        ],
        'bulkApplyPricing' => [
            'application/json',
        ],
        'createSeasonalRuleGroup' => [
            'application/json',
        ],
        'deleteSeasonalRuleGroup' => [
            'application/json',
        ],
        'getLengthOfStayDiscounts' => [
            'application/json',
        ],
        'getLengthOfStayPrices' => [
            'application/json',
        ],
        'getListingPricing' => [
            'application/json',
        ],
        'getListingPricingHistory' => [
            'application/json',
        ],
        'getListingPricingStrategy' => [
            'application/json',
        ],
        'getSeasonalRuleGroup' => [
            'application/json',
        ],
        'listSeasonalRuleGroups' => [
            'application/json',
        ],
        'replaceSeasonalRuleGroup' => [
            'application/json',
        ],
        'setLengthOfStayDiscounts' => [
            'application/json',
        ],
        'setLengthOfStayPrices' => [
            'application/json',
        ],
        'updateListingPricing' => [
            'application/json',
        ],
        'updateListingPricingStrategy' => [
            'application/json',
        ],
    ];

    /**
     * @param ClientInterface|null $client
     * @param Configuration|null   $config
     * @param HeaderSelector|null  $selector
     * @param int                  $hostIndex (Optional) host index to select the list of hosts if defined in the OpenAPI spec
     */
    public function __construct(
        ?ClientInterface $client = null,
        ?Configuration $config = null,
        ?HeaderSelector $selector = null,
        int $hostIndex = 0
    ) {
        $this->client = $client ?: new Client();
        $this->config = $config ?: Configuration::getDefaultConfiguration();
        $this->headerSelector = $selector ?: new HeaderSelector();
        $this->hostIndex = $hostIndex;
    }

    /**
     * Set the host index
     *
     * @param int $hostIndex Host index (required)
     */
    public function setHostIndex(int $hostIndex): void
    {
        $this->hostIndex = $hostIndex;
    }

    /**
     * Get the host index
     *
     * @return int Host index
     */
    public function getHostIndex(): int
    {
        return $this->hostIndex;
    }

    /**
     * @return Configuration
     */
    public function getConfig(): Configuration
    {
        return $this->config;
    }

    /**
     * Operation applyListingPricing
     *
     * Apply or decline pricing recommendations
     *
     * @param  int $id id (required)
     * @param  \Repull\Model\ListingPricingApplyRequest $listing_pricing_apply_request listing_pricing_apply_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['applyListingPricing'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\ListingPricingApplyResponse|\Repull\Model\Error
     */
    public function applyListingPricing(
        int $id,
        \Repull\Model\ListingPricingApplyRequest $listing_pricing_apply_request,
        string $contentType = self::contentTypes['applyListingPricing'][0]
    ): \Repull\Model\ListingPricingApplyResponse|\Repull\Model\Error
    {
        list($response) = $this->applyListingPricingWithHttpInfo($id, $listing_pricing_apply_request, $contentType);
        return $response;
    }

    /**
     * Operation applyListingPricingWithHttpInfo
     *
     * Apply or decline pricing recommendations
     *
     * @param  int $id (required)
     * @param  \Repull\Model\ListingPricingApplyRequest $listing_pricing_apply_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['applyListingPricing'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\ListingPricingApplyResponse|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function applyListingPricingWithHttpInfo(
        int $id,
        \Repull\Model\ListingPricingApplyRequest $listing_pricing_apply_request,
        string $contentType = self::contentTypes['applyListingPricing'][0]
    ): array
    {
        $request = $this->applyListingPricingRequest($id, $listing_pricing_apply_request, $contentType);

        try {
            $options = $this->createHttpClientOption();
            try {
                $response = $this->client->send($request, $options);
            } catch (RequestException $e) {
                throw new ApiException(
                    "[{$e->getCode()}] {$e->getMessage()}",
                    (int) $e->getCode(),
                    $e->getResponse() ? $e->getResponse()->getHeaders() : null,
                    $e->getResponse() ? (string) $e->getResponse()->getBody() : null
                );
            } catch (ConnectException $e) {
                throw new ApiException(
                    "[{$e->getCode()}] {$e->getMessage()}",
                    (int) $e->getCode(),
                    null,
                    null
                );
            }

            $statusCode = $response->getStatusCode();

            switch($statusCode) {
                case 200:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\ListingPricingApplyResponse',
                        $request,
                        $response,
                    );
                case 400:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 403:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
            }
            

            if ($statusCode < 200 || $statusCode > 299) {
                throw new ApiException(
                    sprintf(
                        '[%d] Error connecting to the API (%s)',
                        $statusCode,
                        (string) $request->getUri()
                    ),
                    $statusCode,
                    $response->getHeaders(),
                    (string) $response->getBody()
                );
            }

            return $this->handleResponseWithDataType(
                '\Repull\Model\ListingPricingApplyResponse',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\ListingPricingApplyResponse',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 400:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 403:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation applyListingPricingAsync
     *
     * Apply or decline pricing recommendations
     *
     * @param  int $id (required)
     * @param  \Repull\Model\ListingPricingApplyRequest $listing_pricing_apply_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['applyListingPricing'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function applyListingPricingAsync(
        int $id,
        \Repull\Model\ListingPricingApplyRequest $listing_pricing_apply_request,
        string $contentType = self::contentTypes['applyListingPricing'][0]
    ): PromiseInterface
    {
        return $this->applyListingPricingAsyncWithHttpInfo($id, $listing_pricing_apply_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation applyListingPricingAsyncWithHttpInfo
     *
     * Apply or decline pricing recommendations
     *
     * @param  int $id (required)
     * @param  \Repull\Model\ListingPricingApplyRequest $listing_pricing_apply_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['applyListingPricing'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function applyListingPricingAsyncWithHttpInfo(
        int $id,
        \Repull\Model\ListingPricingApplyRequest $listing_pricing_apply_request,
        string $contentType = self::contentTypes['applyListingPricing'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\ListingPricingApplyResponse';
        $request = $this->applyListingPricingRequest($id, $listing_pricing_apply_request, $contentType);

        return $this->client
            ->sendAsync($request, $this->createHttpClientOption())
            ->then(
                function ($response) use ($returnType) {
                    if (in_array($returnType, ['\SplFileObject', '\Psr\Http\Message\StreamInterface'])) {
                        $content = $response->getBody(); //stream goes to serializer
                    } else {
                        $content = (string) $response->getBody();
                        if ($returnType !== 'string') {
                            $content = json_decode($content);
                        }
                    }

                    return [
                        ObjectSerializer::deserialize($content, $returnType, []),
                        $response->getStatusCode(),
                        $response->getHeaders()
                    ];
                },
                function ($exception) {
                    $response = $exception->getResponse();
                    $statusCode = $response->getStatusCode();
                    throw new ApiException(
                        sprintf(
                            '[%d] Error connecting to the API (%s)',
                            $statusCode,
                            $exception->getRequest()->getUri()
                        ),
                        $statusCode,
                        $response->getHeaders(),
                        (string) $response->getBody()
                    );
                }
            );
    }

    /**
     * Create request for operation 'applyListingPricing'
     *
     * @param  int $id (required)
     * @param  \Repull\Model\ListingPricingApplyRequest $listing_pricing_apply_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['applyListingPricing'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function applyListingPricingRequest(
        int $id,
        \Repull\Model\ListingPricingApplyRequest $listing_pricing_apply_request,
        string $contentType = self::contentTypes['applyListingPricing'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling applyListingPricing'
            );
        }

        // verify the required parameter 'listing_pricing_apply_request' is set
        if ($listing_pricing_apply_request === null || (is_array($listing_pricing_apply_request) && count($listing_pricing_apply_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $listing_pricing_apply_request when calling applyListingPricing'
            );
        }


        $resourcePath = '/v1/listings/{id}/pricing';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;



        // path params
        if ($id !== null) {
            $resourcePath = str_replace(
                '{id}',
                ObjectSerializer::toPathValue($id),
                $resourcePath
            );
        }


        $headers = $this->headerSelector->selectHeaders(
            ['application/json', ],
            $contentType,
            $multipart
        );

        // for model (json/xml)
        if (isset($listing_pricing_apply_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($listing_pricing_apply_request));
            } else {
                $httpBody = $listing_pricing_apply_request;
            }
        } elseif (count($formParams) > 0) {
            if ($multipart) {
                $multipartContents = [];
                foreach ($formParams as $formParamName => $formParamValue) {
                    $formParamValueItems = is_array($formParamValue) ? $formParamValue : [$formParamValue];
                    foreach ($formParamValueItems as $formParamValueItem) {
                        $multipartContents[] = [
                            'name' => $formParamName,
                            'contents' => $formParamValueItem
                        ];
                    }
                }
                // for HTTP post (form)
                $httpBody = new MultipartStream($multipartContents);

            } elseif (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the form parameters
                $httpBody = \GuzzleHttp\Utils::jsonEncode($formParams);
            } else {
                // for HTTP post (form)
                $httpBody = ObjectSerializer::buildQuery($formParams);
            }
        }

        // this endpoint requires Bearer (API Key) authentication (access token)
        if (!empty($this->config->getAccessToken())) {
            $headers['Authorization'] = 'Bearer ' . $this->config->getAccessToken();
        }

        $defaultHeaders = [];
        if ($this->config->getUserAgent()) {
            $defaultHeaders['User-Agent'] = $this->config->getUserAgent();
        }

        $headers = array_merge(
            $defaultHeaders,
            $headerParams,
            $headers
        );

        $operationHost = $this->config->getHost();
        $query = ObjectSerializer::buildQuery($queryParams);
        return new Request(
            'POST',
            $operationHost . $resourcePath . ($query ? "?{$query}" : ''),
            $headers,
            $httpBody
        );
    }

    /**
     * Operation bulkApplyPricing
     *
     * Bulk apply or decline pricing recommendations
     *
     * @param  \Repull\Model\BulkPricingRequest $bulk_pricing_request bulk_pricing_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['bulkApplyPricing'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\BulkPricingResponse|\Repull\Model\Error
     */
    public function bulkApplyPricing(
        \Repull\Model\BulkPricingRequest $bulk_pricing_request,
        string $contentType = self::contentTypes['bulkApplyPricing'][0]
    ): \Repull\Model\BulkPricingResponse|\Repull\Model\Error
    {
        list($response) = $this->bulkApplyPricingWithHttpInfo($bulk_pricing_request, $contentType);
        return $response;
    }

    /**
     * Operation bulkApplyPricingWithHttpInfo
     *
     * Bulk apply or decline pricing recommendations
     *
     * @param  \Repull\Model\BulkPricingRequest $bulk_pricing_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['bulkApplyPricing'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\BulkPricingResponse|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function bulkApplyPricingWithHttpInfo(
        \Repull\Model\BulkPricingRequest $bulk_pricing_request,
        string $contentType = self::contentTypes['bulkApplyPricing'][0]
    ): array
    {
        $request = $this->bulkApplyPricingRequest($bulk_pricing_request, $contentType);

        try {
            $options = $this->createHttpClientOption();
            try {
                $response = $this->client->send($request, $options);
            } catch (RequestException $e) {
                throw new ApiException(
                    "[{$e->getCode()}] {$e->getMessage()}",
                    (int) $e->getCode(),
                    $e->getResponse() ? $e->getResponse()->getHeaders() : null,
                    $e->getResponse() ? (string) $e->getResponse()->getBody() : null
                );
            } catch (ConnectException $e) {
                throw new ApiException(
                    "[{$e->getCode()}] {$e->getMessage()}",
                    (int) $e->getCode(),
                    null,
                    null
                );
            }

            $statusCode = $response->getStatusCode();

            switch($statusCode) {
                case 200:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\BulkPricingResponse',
                        $request,
                        $response,
                    );
                case 400:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 401:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 403:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 422:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 502:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
            }
            

            if ($statusCode < 200 || $statusCode > 299) {
                throw new ApiException(
                    sprintf(
                        '[%d] Error connecting to the API (%s)',
                        $statusCode,
                        (string) $request->getUri()
                    ),
                    $statusCode,
                    $response->getHeaders(),
                    (string) $response->getBody()
                );
            }

            return $this->handleResponseWithDataType(
                '\Repull\Model\BulkPricingResponse',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\BulkPricingResponse',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 400:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 401:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 403:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 422:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 502:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation bulkApplyPricingAsync
     *
     * Bulk apply or decline pricing recommendations
     *
     * @param  \Repull\Model\BulkPricingRequest $bulk_pricing_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['bulkApplyPricing'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function bulkApplyPricingAsync(
        \Repull\Model\BulkPricingRequest $bulk_pricing_request,
        string $contentType = self::contentTypes['bulkApplyPricing'][0]
    ): PromiseInterface
    {
        return $this->bulkApplyPricingAsyncWithHttpInfo($bulk_pricing_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation bulkApplyPricingAsyncWithHttpInfo
     *
     * Bulk apply or decline pricing recommendations
     *
     * @param  \Repull\Model\BulkPricingRequest $bulk_pricing_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['bulkApplyPricing'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function bulkApplyPricingAsyncWithHttpInfo(
        \Repull\Model\BulkPricingRequest $bulk_pricing_request,
        string $contentType = self::contentTypes['bulkApplyPricing'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\BulkPricingResponse';
        $request = $this->bulkApplyPricingRequest($bulk_pricing_request, $contentType);

        return $this->client
            ->sendAsync($request, $this->createHttpClientOption())
            ->then(
                function ($response) use ($returnType) {
                    if (in_array($returnType, ['\SplFileObject', '\Psr\Http\Message\StreamInterface'])) {
                        $content = $response->getBody(); //stream goes to serializer
                    } else {
                        $content = (string) $response->getBody();
                        if ($returnType !== 'string') {
                            $content = json_decode($content);
                        }
                    }

                    return [
                        ObjectSerializer::deserialize($content, $returnType, []),
                        $response->getStatusCode(),
                        $response->getHeaders()
                    ];
                },
                function ($exception) {
                    $response = $exception->getResponse();
                    $statusCode = $response->getStatusCode();
                    throw new ApiException(
                        sprintf(
                            '[%d] Error connecting to the API (%s)',
                            $statusCode,
                            $exception->getRequest()->getUri()
                        ),
                        $statusCode,
                        $response->getHeaders(),
                        (string) $response->getBody()
                    );
                }
            );
    }

    /**
     * Create request for operation 'bulkApplyPricing'
     *
     * @param  \Repull\Model\BulkPricingRequest $bulk_pricing_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['bulkApplyPricing'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function bulkApplyPricingRequest(
        \Repull\Model\BulkPricingRequest $bulk_pricing_request,
        string $contentType = self::contentTypes['bulkApplyPricing'][0]
    ): Request
    {

        // verify the required parameter 'bulk_pricing_request' is set
        if ($bulk_pricing_request === null || (is_array($bulk_pricing_request) && count($bulk_pricing_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $bulk_pricing_request when calling bulkApplyPricing'
            );
        }


        $resourcePath = '/v1/listings/pricing/bulk';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;





        $headers = $this->headerSelector->selectHeaders(
            ['application/json', ],
            $contentType,
            $multipart
        );

        // for model (json/xml)
        if (isset($bulk_pricing_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($bulk_pricing_request));
            } else {
                $httpBody = $bulk_pricing_request;
            }
        } elseif (count($formParams) > 0) {
            if ($multipart) {
                $multipartContents = [];
                foreach ($formParams as $formParamName => $formParamValue) {
                    $formParamValueItems = is_array($formParamValue) ? $formParamValue : [$formParamValue];
                    foreach ($formParamValueItems as $formParamValueItem) {
                        $multipartContents[] = [
                            'name' => $formParamName,
                            'contents' => $formParamValueItem
                        ];
                    }
                }
                // for HTTP post (form)
                $httpBody = new MultipartStream($multipartContents);

            } elseif (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the form parameters
                $httpBody = \GuzzleHttp\Utils::jsonEncode($formParams);
            } else {
                // for HTTP post (form)
                $httpBody = ObjectSerializer::buildQuery($formParams);
            }
        }

        // this endpoint requires Bearer (API Key) authentication (access token)
        if (!empty($this->config->getAccessToken())) {
            $headers['Authorization'] = 'Bearer ' . $this->config->getAccessToken();
        }

        $defaultHeaders = [];
        if ($this->config->getUserAgent()) {
            $defaultHeaders['User-Agent'] = $this->config->getUserAgent();
        }

        $headers = array_merge(
            $defaultHeaders,
            $headerParams,
            $headers
        );

        $operationHost = $this->config->getHost();
        $query = ObjectSerializer::buildQuery($queryParams);
        return new Request(
            'POST',
            $operationHost . $resourcePath . ($query ? "?{$query}" : ''),
            $headers,
            $httpBody
        );
    }

    /**
     * Operation createSeasonalRuleGroup
     *
     * Create a seasonal rule group
     *
     * @param  \Repull\Model\CreateSeasonalRuleGroupRequest $create_seasonal_rule_group_request create_seasonal_rule_group_request (required)
     * @param  string|null $account The Airbnb account (&#x60;airbnb:&lt;host id&gt;&#x60;, the &#x60;externalAccountId&#x60; of &#x60;GET /v1/connect/airbnb&#x60;). Rule groups belong to an Airbnb account, not a listing. Optional when the workspace has one connected Airbnb account. (optional)
     * @param  string|null $pricing_model Airbnb keeps separate groups for listings on Standard pricing (&#x60;standard&#x60;) and on LOS records (&#x60;los&#x60;). (optional, default to 'standard')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['createSeasonalRuleGroup'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\ListSeasonalRuleGroups200Response|\Repull\Model\Error
     */
    public function createSeasonalRuleGroup(
        \Repull\Model\CreateSeasonalRuleGroupRequest $create_seasonal_rule_group_request,
        ?string $account = null,
        ?string $pricing_model = 'standard',
        string $contentType = self::contentTypes['createSeasonalRuleGroup'][0]
    ): \Repull\Model\ListSeasonalRuleGroups200Response|\Repull\Model\Error
    {
        list($response) = $this->createSeasonalRuleGroupWithHttpInfo($create_seasonal_rule_group_request, $account, $pricing_model, $contentType);
        return $response;
    }

    /**
     * Operation createSeasonalRuleGroupWithHttpInfo
     *
     * Create a seasonal rule group
     *
     * @param  \Repull\Model\CreateSeasonalRuleGroupRequest $create_seasonal_rule_group_request (required)
     * @param  string|null $account The Airbnb account (&#x60;airbnb:&lt;host id&gt;&#x60;, the &#x60;externalAccountId&#x60; of &#x60;GET /v1/connect/airbnb&#x60;). Rule groups belong to an Airbnb account, not a listing. Optional when the workspace has one connected Airbnb account. (optional)
     * @param  string|null $pricing_model Airbnb keeps separate groups for listings on Standard pricing (&#x60;standard&#x60;) and on LOS records (&#x60;los&#x60;). (optional, default to 'standard')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['createSeasonalRuleGroup'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\ListSeasonalRuleGroups200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function createSeasonalRuleGroupWithHttpInfo(
        \Repull\Model\CreateSeasonalRuleGroupRequest $create_seasonal_rule_group_request,
        ?string $account = null,
        ?string $pricing_model = 'standard',
        string $contentType = self::contentTypes['createSeasonalRuleGroup'][0]
    ): array
    {
        $request = $this->createSeasonalRuleGroupRequest($create_seasonal_rule_group_request, $account, $pricing_model, $contentType);

        try {
            $options = $this->createHttpClientOption();
            try {
                $response = $this->client->send($request, $options);
            } catch (RequestException $e) {
                throw new ApiException(
                    "[{$e->getCode()}] {$e->getMessage()}",
                    (int) $e->getCode(),
                    $e->getResponse() ? $e->getResponse()->getHeaders() : null,
                    $e->getResponse() ? (string) $e->getResponse()->getBody() : null
                );
            } catch (ConnectException $e) {
                throw new ApiException(
                    "[{$e->getCode()}] {$e->getMessage()}",
                    (int) $e->getCode(),
                    null,
                    null
                );
            }

            $statusCode = $response->getStatusCode();

            switch($statusCode) {
                case 201:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\ListSeasonalRuleGroups200Response',
                        $request,
                        $response,
                    );
                case 401:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 403:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 404:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 422:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 429:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 502:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
            }
            

            if ($statusCode < 200 || $statusCode > 299) {
                throw new ApiException(
                    sprintf(
                        '[%d] Error connecting to the API (%s)',
                        $statusCode,
                        (string) $request->getUri()
                    ),
                    $statusCode,
                    $response->getHeaders(),
                    (string) $response->getBody()
                );
            }

            return $this->handleResponseWithDataType(
                '\Repull\Model\ListSeasonalRuleGroups200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 201:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\ListSeasonalRuleGroups200Response',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 401:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 403:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 404:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 422:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 429:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 502:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation createSeasonalRuleGroupAsync
     *
     * Create a seasonal rule group
     *
     * @param  \Repull\Model\CreateSeasonalRuleGroupRequest $create_seasonal_rule_group_request (required)
     * @param  string|null $account The Airbnb account (&#x60;airbnb:&lt;host id&gt;&#x60;, the &#x60;externalAccountId&#x60; of &#x60;GET /v1/connect/airbnb&#x60;). Rule groups belong to an Airbnb account, not a listing. Optional when the workspace has one connected Airbnb account. (optional)
     * @param  string|null $pricing_model Airbnb keeps separate groups for listings on Standard pricing (&#x60;standard&#x60;) and on LOS records (&#x60;los&#x60;). (optional, default to 'standard')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['createSeasonalRuleGroup'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function createSeasonalRuleGroupAsync(
        \Repull\Model\CreateSeasonalRuleGroupRequest $create_seasonal_rule_group_request,
        ?string $account = null,
        ?string $pricing_model = 'standard',
        string $contentType = self::contentTypes['createSeasonalRuleGroup'][0]
    ): PromiseInterface
    {
        return $this->createSeasonalRuleGroupAsyncWithHttpInfo($create_seasonal_rule_group_request, $account, $pricing_model, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation createSeasonalRuleGroupAsyncWithHttpInfo
     *
     * Create a seasonal rule group
     *
     * @param  \Repull\Model\CreateSeasonalRuleGroupRequest $create_seasonal_rule_group_request (required)
     * @param  string|null $account The Airbnb account (&#x60;airbnb:&lt;host id&gt;&#x60;, the &#x60;externalAccountId&#x60; of &#x60;GET /v1/connect/airbnb&#x60;). Rule groups belong to an Airbnb account, not a listing. Optional when the workspace has one connected Airbnb account. (optional)
     * @param  string|null $pricing_model Airbnb keeps separate groups for listings on Standard pricing (&#x60;standard&#x60;) and on LOS records (&#x60;los&#x60;). (optional, default to 'standard')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['createSeasonalRuleGroup'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function createSeasonalRuleGroupAsyncWithHttpInfo(
        \Repull\Model\CreateSeasonalRuleGroupRequest $create_seasonal_rule_group_request,
        ?string $account = null,
        ?string $pricing_model = 'standard',
        string $contentType = self::contentTypes['createSeasonalRuleGroup'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\ListSeasonalRuleGroups200Response';
        $request = $this->createSeasonalRuleGroupRequest($create_seasonal_rule_group_request, $account, $pricing_model, $contentType);

        return $this->client
            ->sendAsync($request, $this->createHttpClientOption())
            ->then(
                function ($response) use ($returnType) {
                    if (in_array($returnType, ['\SplFileObject', '\Psr\Http\Message\StreamInterface'])) {
                        $content = $response->getBody(); //stream goes to serializer
                    } else {
                        $content = (string) $response->getBody();
                        if ($returnType !== 'string') {
                            $content = json_decode($content);
                        }
                    }

                    return [
                        ObjectSerializer::deserialize($content, $returnType, []),
                        $response->getStatusCode(),
                        $response->getHeaders()
                    ];
                },
                function ($exception) {
                    $response = $exception->getResponse();
                    $statusCode = $response->getStatusCode();
                    throw new ApiException(
                        sprintf(
                            '[%d] Error connecting to the API (%s)',
                            $statusCode,
                            $exception->getRequest()->getUri()
                        ),
                        $statusCode,
                        $response->getHeaders(),
                        (string) $response->getBody()
                    );
                }
            );
    }

    /**
     * Create request for operation 'createSeasonalRuleGroup'
     *
     * @param  \Repull\Model\CreateSeasonalRuleGroupRequest $create_seasonal_rule_group_request (required)
     * @param  string|null $account The Airbnb account (&#x60;airbnb:&lt;host id&gt;&#x60;, the &#x60;externalAccountId&#x60; of &#x60;GET /v1/connect/airbnb&#x60;). Rule groups belong to an Airbnb account, not a listing. Optional when the workspace has one connected Airbnb account. (optional)
     * @param  string|null $pricing_model Airbnb keeps separate groups for listings on Standard pricing (&#x60;standard&#x60;) and on LOS records (&#x60;los&#x60;). (optional, default to 'standard')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['createSeasonalRuleGroup'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function createSeasonalRuleGroupRequest(
        \Repull\Model\CreateSeasonalRuleGroupRequest $create_seasonal_rule_group_request,
        ?string $account = null,
        ?string $pricing_model = 'standard',
        string $contentType = self::contentTypes['createSeasonalRuleGroup'][0]
    ): Request
    {

        // verify the required parameter 'create_seasonal_rule_group_request' is set
        if ($create_seasonal_rule_group_request === null || (is_array($create_seasonal_rule_group_request) && count($create_seasonal_rule_group_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $create_seasonal_rule_group_request when calling createSeasonalRuleGroup'
            );
        }




        $resourcePath = '/v1/pricing/seasonal-rule-groups';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $account,
            'account', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $pricing_model,
            'pricingModel', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);




        $headers = $this->headerSelector->selectHeaders(
            ['application/json', ],
            $contentType,
            $multipart
        );

        // for model (json/xml)
        if (isset($create_seasonal_rule_group_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($create_seasonal_rule_group_request));
            } else {
                $httpBody = $create_seasonal_rule_group_request;
            }
        } elseif (count($formParams) > 0) {
            if ($multipart) {
                $multipartContents = [];
                foreach ($formParams as $formParamName => $formParamValue) {
                    $formParamValueItems = is_array($formParamValue) ? $formParamValue : [$formParamValue];
                    foreach ($formParamValueItems as $formParamValueItem) {
                        $multipartContents[] = [
                            'name' => $formParamName,
                            'contents' => $formParamValueItem
                        ];
                    }
                }
                // for HTTP post (form)
                $httpBody = new MultipartStream($multipartContents);

            } elseif (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the form parameters
                $httpBody = \GuzzleHttp\Utils::jsonEncode($formParams);
            } else {
                // for HTTP post (form)
                $httpBody = ObjectSerializer::buildQuery($formParams);
            }
        }

        // this endpoint requires Bearer (API Key) authentication (access token)
        if (!empty($this->config->getAccessToken())) {
            $headers['Authorization'] = 'Bearer ' . $this->config->getAccessToken();
        }

        $defaultHeaders = [];
        if ($this->config->getUserAgent()) {
            $defaultHeaders['User-Agent'] = $this->config->getUserAgent();
        }

        $headers = array_merge(
            $defaultHeaders,
            $headerParams,
            $headers
        );

        $operationHost = $this->config->getHost();
        $query = ObjectSerializer::buildQuery($queryParams);
        return new Request(
            'POST',
            $operationHost . $resourcePath . ($query ? "?{$query}" : ''),
            $headers,
            $httpBody
        );
    }

    /**
     * Operation deleteSeasonalRuleGroup
     *
     * Delete a seasonal rule group
     *
     * @param  string $id Airbnb&#39;s rule group id. (required)
     * @param  string|null $account The Airbnb account (&#x60;airbnb:&lt;host id&gt;&#x60;, the &#x60;externalAccountId&#x60; of &#x60;GET /v1/connect/airbnb&#x60;). Rule groups belong to an Airbnb account, not a listing. Optional when the workspace has one connected Airbnb account. (optional)
     * @param  string|null $pricing_model Airbnb keeps separate groups for listings on Standard pricing (&#x60;standard&#x60;) and on LOS records (&#x60;los&#x60;). (optional, default to 'standard')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['deleteSeasonalRuleGroup'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\DeleteSeasonalRuleGroup200Response|\Repull\Model\Error
     */
    public function deleteSeasonalRuleGroup(
        string $id,
        ?string $account = null,
        ?string $pricing_model = 'standard',
        string $contentType = self::contentTypes['deleteSeasonalRuleGroup'][0]
    ): \Repull\Model\DeleteSeasonalRuleGroup200Response|\Repull\Model\Error
    {
        list($response) = $this->deleteSeasonalRuleGroupWithHttpInfo($id, $account, $pricing_model, $contentType);
        return $response;
    }

    /**
     * Operation deleteSeasonalRuleGroupWithHttpInfo
     *
     * Delete a seasonal rule group
     *
     * @param  string $id Airbnb&#39;s rule group id. (required)
     * @param  string|null $account The Airbnb account (&#x60;airbnb:&lt;host id&gt;&#x60;, the &#x60;externalAccountId&#x60; of &#x60;GET /v1/connect/airbnb&#x60;). Rule groups belong to an Airbnb account, not a listing. Optional when the workspace has one connected Airbnb account. (optional)
     * @param  string|null $pricing_model Airbnb keeps separate groups for listings on Standard pricing (&#x60;standard&#x60;) and on LOS records (&#x60;los&#x60;). (optional, default to 'standard')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['deleteSeasonalRuleGroup'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\DeleteSeasonalRuleGroup200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function deleteSeasonalRuleGroupWithHttpInfo(
        string $id,
        ?string $account = null,
        ?string $pricing_model = 'standard',
        string $contentType = self::contentTypes['deleteSeasonalRuleGroup'][0]
    ): array
    {
        $request = $this->deleteSeasonalRuleGroupRequest($id, $account, $pricing_model, $contentType);

        try {
            $options = $this->createHttpClientOption();
            try {
                $response = $this->client->send($request, $options);
            } catch (RequestException $e) {
                throw new ApiException(
                    "[{$e->getCode()}] {$e->getMessage()}",
                    (int) $e->getCode(),
                    $e->getResponse() ? $e->getResponse()->getHeaders() : null,
                    $e->getResponse() ? (string) $e->getResponse()->getBody() : null
                );
            } catch (ConnectException $e) {
                throw new ApiException(
                    "[{$e->getCode()}] {$e->getMessage()}",
                    (int) $e->getCode(),
                    null,
                    null
                );
            }

            $statusCode = $response->getStatusCode();

            switch($statusCode) {
                case 200:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\DeleteSeasonalRuleGroup200Response',
                        $request,
                        $response,
                    );
                case 401:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 403:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 404:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 422:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 429:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 502:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
            }
            

            if ($statusCode < 200 || $statusCode > 299) {
                throw new ApiException(
                    sprintf(
                        '[%d] Error connecting to the API (%s)',
                        $statusCode,
                        (string) $request->getUri()
                    ),
                    $statusCode,
                    $response->getHeaders(),
                    (string) $response->getBody()
                );
            }

            return $this->handleResponseWithDataType(
                '\Repull\Model\DeleteSeasonalRuleGroup200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\DeleteSeasonalRuleGroup200Response',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 401:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 403:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 404:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 422:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 429:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 502:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation deleteSeasonalRuleGroupAsync
     *
     * Delete a seasonal rule group
     *
     * @param  string $id Airbnb&#39;s rule group id. (required)
     * @param  string|null $account The Airbnb account (&#x60;airbnb:&lt;host id&gt;&#x60;, the &#x60;externalAccountId&#x60; of &#x60;GET /v1/connect/airbnb&#x60;). Rule groups belong to an Airbnb account, not a listing. Optional when the workspace has one connected Airbnb account. (optional)
     * @param  string|null $pricing_model Airbnb keeps separate groups for listings on Standard pricing (&#x60;standard&#x60;) and on LOS records (&#x60;los&#x60;). (optional, default to 'standard')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['deleteSeasonalRuleGroup'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function deleteSeasonalRuleGroupAsync(
        string $id,
        ?string $account = null,
        ?string $pricing_model = 'standard',
        string $contentType = self::contentTypes['deleteSeasonalRuleGroup'][0]
    ): PromiseInterface
    {
        return $this->deleteSeasonalRuleGroupAsyncWithHttpInfo($id, $account, $pricing_model, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation deleteSeasonalRuleGroupAsyncWithHttpInfo
     *
     * Delete a seasonal rule group
     *
     * @param  string $id Airbnb&#39;s rule group id. (required)
     * @param  string|null $account The Airbnb account (&#x60;airbnb:&lt;host id&gt;&#x60;, the &#x60;externalAccountId&#x60; of &#x60;GET /v1/connect/airbnb&#x60;). Rule groups belong to an Airbnb account, not a listing. Optional when the workspace has one connected Airbnb account. (optional)
     * @param  string|null $pricing_model Airbnb keeps separate groups for listings on Standard pricing (&#x60;standard&#x60;) and on LOS records (&#x60;los&#x60;). (optional, default to 'standard')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['deleteSeasonalRuleGroup'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function deleteSeasonalRuleGroupAsyncWithHttpInfo(
        string $id,
        ?string $account = null,
        ?string $pricing_model = 'standard',
        string $contentType = self::contentTypes['deleteSeasonalRuleGroup'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\DeleteSeasonalRuleGroup200Response';
        $request = $this->deleteSeasonalRuleGroupRequest($id, $account, $pricing_model, $contentType);

        return $this->client
            ->sendAsync($request, $this->createHttpClientOption())
            ->then(
                function ($response) use ($returnType) {
                    if (in_array($returnType, ['\SplFileObject', '\Psr\Http\Message\StreamInterface'])) {
                        $content = $response->getBody(); //stream goes to serializer
                    } else {
                        $content = (string) $response->getBody();
                        if ($returnType !== 'string') {
                            $content = json_decode($content);
                        }
                    }

                    return [
                        ObjectSerializer::deserialize($content, $returnType, []),
                        $response->getStatusCode(),
                        $response->getHeaders()
                    ];
                },
                function ($exception) {
                    $response = $exception->getResponse();
                    $statusCode = $response->getStatusCode();
                    throw new ApiException(
                        sprintf(
                            '[%d] Error connecting to the API (%s)',
                            $statusCode,
                            $exception->getRequest()->getUri()
                        ),
                        $statusCode,
                        $response->getHeaders(),
                        (string) $response->getBody()
                    );
                }
            );
    }

    /**
     * Create request for operation 'deleteSeasonalRuleGroup'
     *
     * @param  string $id Airbnb&#39;s rule group id. (required)
     * @param  string|null $account The Airbnb account (&#x60;airbnb:&lt;host id&gt;&#x60;, the &#x60;externalAccountId&#x60; of &#x60;GET /v1/connect/airbnb&#x60;). Rule groups belong to an Airbnb account, not a listing. Optional when the workspace has one connected Airbnb account. (optional)
     * @param  string|null $pricing_model Airbnb keeps separate groups for listings on Standard pricing (&#x60;standard&#x60;) and on LOS records (&#x60;los&#x60;). (optional, default to 'standard')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['deleteSeasonalRuleGroup'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function deleteSeasonalRuleGroupRequest(
        string $id,
        ?string $account = null,
        ?string $pricing_model = 'standard',
        string $contentType = self::contentTypes['deleteSeasonalRuleGroup'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling deleteSeasonalRuleGroup'
            );
        }




        $resourcePath = '/v1/pricing/seasonal-rule-groups/{id}';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $account,
            'account', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $pricing_model,
            'pricingModel', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);


        // path params
        if ($id !== null) {
            $resourcePath = str_replace(
                '{id}',
                ObjectSerializer::toPathValue($id),
                $resourcePath
            );
        }


        $headers = $this->headerSelector->selectHeaders(
            ['application/json', ],
            $contentType,
            $multipart
        );

        // for model (json/xml)
        if (count($formParams) > 0) {
            if ($multipart) {
                $multipartContents = [];
                foreach ($formParams as $formParamName => $formParamValue) {
                    $formParamValueItems = is_array($formParamValue) ? $formParamValue : [$formParamValue];
                    foreach ($formParamValueItems as $formParamValueItem) {
                        $multipartContents[] = [
                            'name' => $formParamName,
                            'contents' => $formParamValueItem
                        ];
                    }
                }
                // for HTTP post (form)
                $httpBody = new MultipartStream($multipartContents);

            } elseif (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the form parameters
                $httpBody = \GuzzleHttp\Utils::jsonEncode($formParams);
            } else {
                // for HTTP post (form)
                $httpBody = ObjectSerializer::buildQuery($formParams);
            }
        }

        // this endpoint requires Bearer (API Key) authentication (access token)
        if (!empty($this->config->getAccessToken())) {
            $headers['Authorization'] = 'Bearer ' . $this->config->getAccessToken();
        }

        $defaultHeaders = [];
        if ($this->config->getUserAgent()) {
            $defaultHeaders['User-Agent'] = $this->config->getUserAgent();
        }

        $headers = array_merge(
            $defaultHeaders,
            $headerParams,
            $headers
        );

        $operationHost = $this->config->getHost();
        $query = ObjectSerializer::buildQuery($queryParams);
        return new Request(
            'DELETE',
            $operationHost . $resourcePath . ($query ? "?{$query}" : ''),
            $headers,
            $httpBody
        );
    }

    /**
     * Operation getLengthOfStayDiscounts
     *
     * Get length-of-stay discounts
     *
     * @param  int $id Listing ID (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getLengthOfStayDiscounts'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\GetLengthOfStayDiscounts200Response|\Repull\Model\Error
     */
    public function getLengthOfStayDiscounts(
        int $id,
        string $contentType = self::contentTypes['getLengthOfStayDiscounts'][0]
    ): \Repull\Model\GetLengthOfStayDiscounts200Response|\Repull\Model\Error
    {
        list($response) = $this->getLengthOfStayDiscountsWithHttpInfo($id, $contentType);
        return $response;
    }

    /**
     * Operation getLengthOfStayDiscountsWithHttpInfo
     *
     * Get length-of-stay discounts
     *
     * @param  int $id Listing ID (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getLengthOfStayDiscounts'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\GetLengthOfStayDiscounts200Response|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function getLengthOfStayDiscountsWithHttpInfo(
        int $id,
        string $contentType = self::contentTypes['getLengthOfStayDiscounts'][0]
    ): array
    {
        $request = $this->getLengthOfStayDiscountsRequest($id, $contentType);

        try {
            $options = $this->createHttpClientOption();
            try {
                $response = $this->client->send($request, $options);
            } catch (RequestException $e) {
                throw new ApiException(
                    "[{$e->getCode()}] {$e->getMessage()}",
                    (int) $e->getCode(),
                    $e->getResponse() ? $e->getResponse()->getHeaders() : null,
                    $e->getResponse() ? (string) $e->getResponse()->getBody() : null
                );
            } catch (ConnectException $e) {
                throw new ApiException(
                    "[{$e->getCode()}] {$e->getMessage()}",
                    (int) $e->getCode(),
                    null,
                    null
                );
            }

            $statusCode = $response->getStatusCode();

            switch($statusCode) {
                case 200:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\GetLengthOfStayDiscounts200Response',
                        $request,
                        $response,
                    );
                case 403:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 404:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
            }
            

            if ($statusCode < 200 || $statusCode > 299) {
                throw new ApiException(
                    sprintf(
                        '[%d] Error connecting to the API (%s)',
                        $statusCode,
                        (string) $request->getUri()
                    ),
                    $statusCode,
                    $response->getHeaders(),
                    (string) $response->getBody()
                );
            }

            return $this->handleResponseWithDataType(
                '\Repull\Model\GetLengthOfStayDiscounts200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\GetLengthOfStayDiscounts200Response',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 403:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 404:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation getLengthOfStayDiscountsAsync
     *
     * Get length-of-stay discounts
     *
     * @param  int $id Listing ID (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getLengthOfStayDiscounts'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getLengthOfStayDiscountsAsync(
        int $id,
        string $contentType = self::contentTypes['getLengthOfStayDiscounts'][0]
    ): PromiseInterface
    {
        return $this->getLengthOfStayDiscountsAsyncWithHttpInfo($id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation getLengthOfStayDiscountsAsyncWithHttpInfo
     *
     * Get length-of-stay discounts
     *
     * @param  int $id Listing ID (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getLengthOfStayDiscounts'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getLengthOfStayDiscountsAsyncWithHttpInfo(
        int $id,
        string $contentType = self::contentTypes['getLengthOfStayDiscounts'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\GetLengthOfStayDiscounts200Response';
        $request = $this->getLengthOfStayDiscountsRequest($id, $contentType);

        return $this->client
            ->sendAsync($request, $this->createHttpClientOption())
            ->then(
                function ($response) use ($returnType) {
                    if (in_array($returnType, ['\SplFileObject', '\Psr\Http\Message\StreamInterface'])) {
                        $content = $response->getBody(); //stream goes to serializer
                    } else {
                        $content = (string) $response->getBody();
                        if ($returnType !== 'string') {
                            $content = json_decode($content);
                        }
                    }

                    return [
                        ObjectSerializer::deserialize($content, $returnType, []),
                        $response->getStatusCode(),
                        $response->getHeaders()
                    ];
                },
                function ($exception) {
                    $response = $exception->getResponse();
                    $statusCode = $response->getStatusCode();
                    throw new ApiException(
                        sprintf(
                            '[%d] Error connecting to the API (%s)',
                            $statusCode,
                            $exception->getRequest()->getUri()
                        ),
                        $statusCode,
                        $response->getHeaders(),
                        (string) $response->getBody()
                    );
                }
            );
    }

    /**
     * Create request for operation 'getLengthOfStayDiscounts'
     *
     * @param  int $id Listing ID (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getLengthOfStayDiscounts'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function getLengthOfStayDiscountsRequest(
        int $id,
        string $contentType = self::contentTypes['getLengthOfStayDiscounts'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling getLengthOfStayDiscounts'
            );
        }


        $resourcePath = '/v1/listings/{id}/pricing/length-of-stay';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;



        // path params
        if ($id !== null) {
            $resourcePath = str_replace(
                '{id}',
                ObjectSerializer::toPathValue($id),
                $resourcePath
            );
        }


        $headers = $this->headerSelector->selectHeaders(
            ['application/json', ],
            $contentType,
            $multipart
        );

        // for model (json/xml)
        if (count($formParams) > 0) {
            if ($multipart) {
                $multipartContents = [];
                foreach ($formParams as $formParamName => $formParamValue) {
                    $formParamValueItems = is_array($formParamValue) ? $formParamValue : [$formParamValue];
                    foreach ($formParamValueItems as $formParamValueItem) {
                        $multipartContents[] = [
                            'name' => $formParamName,
                            'contents' => $formParamValueItem
                        ];
                    }
                }
                // for HTTP post (form)
                $httpBody = new MultipartStream($multipartContents);

            } elseif (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the form parameters
                $httpBody = \GuzzleHttp\Utils::jsonEncode($formParams);
            } else {
                // for HTTP post (form)
                $httpBody = ObjectSerializer::buildQuery($formParams);
            }
        }

        // this endpoint requires Bearer (API Key) authentication (access token)
        if (!empty($this->config->getAccessToken())) {
            $headers['Authorization'] = 'Bearer ' . $this->config->getAccessToken();
        }

        $defaultHeaders = [];
        if ($this->config->getUserAgent()) {
            $defaultHeaders['User-Agent'] = $this->config->getUserAgent();
        }

        $headers = array_merge(
            $defaultHeaders,
            $headerParams,
            $headers
        );

        $operationHost = $this->config->getHost();
        $query = ObjectSerializer::buildQuery($queryParams);
        return new Request(
            'GET',
            $operationHost . $resourcePath . ($query ? "?{$query}" : ''),
            $headers,
            $httpBody
        );
    }

    /**
     * Operation getLengthOfStayPrices
     *
     * Read back the length-of-stay prices Repull sent (beta)
     *
     * @param  int $id Listing ID (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getLengthOfStayPrices'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\GetLengthOfStayPrices200Response|\Repull\Model\Error
     */
    public function getLengthOfStayPrices(
        int $id,
        string $contentType = self::contentTypes['getLengthOfStayPrices'][0]
    ): \Repull\Model\GetLengthOfStayPrices200Response|\Repull\Model\Error
    {
        list($response) = $this->getLengthOfStayPricesWithHttpInfo($id, $contentType);
        return $response;
    }

    /**
     * Operation getLengthOfStayPricesWithHttpInfo
     *
     * Read back the length-of-stay prices Repull sent (beta)
     *
     * @param  int $id Listing ID (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getLengthOfStayPrices'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\GetLengthOfStayPrices200Response|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function getLengthOfStayPricesWithHttpInfo(
        int $id,
        string $contentType = self::contentTypes['getLengthOfStayPrices'][0]
    ): array
    {
        $request = $this->getLengthOfStayPricesRequest($id, $contentType);

        try {
            $options = $this->createHttpClientOption();
            try {
                $response = $this->client->send($request, $options);
            } catch (RequestException $e) {
                throw new ApiException(
                    "[{$e->getCode()}] {$e->getMessage()}",
                    (int) $e->getCode(),
                    $e->getResponse() ? $e->getResponse()->getHeaders() : null,
                    $e->getResponse() ? (string) $e->getResponse()->getBody() : null
                );
            } catch (ConnectException $e) {
                throw new ApiException(
                    "[{$e->getCode()}] {$e->getMessage()}",
                    (int) $e->getCode(),
                    null,
                    null
                );
            }

            $statusCode = $response->getStatusCode();

            switch($statusCode) {
                case 200:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\GetLengthOfStayPrices200Response',
                        $request,
                        $response,
                    );
                case 403:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 404:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
            }
            

            if ($statusCode < 200 || $statusCode > 299) {
                throw new ApiException(
                    sprintf(
                        '[%d] Error connecting to the API (%s)',
                        $statusCode,
                        (string) $request->getUri()
                    ),
                    $statusCode,
                    $response->getHeaders(),
                    (string) $response->getBody()
                );
            }

            return $this->handleResponseWithDataType(
                '\Repull\Model\GetLengthOfStayPrices200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\GetLengthOfStayPrices200Response',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 403:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 404:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation getLengthOfStayPricesAsync
     *
     * Read back the length-of-stay prices Repull sent (beta)
     *
     * @param  int $id Listing ID (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getLengthOfStayPrices'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getLengthOfStayPricesAsync(
        int $id,
        string $contentType = self::contentTypes['getLengthOfStayPrices'][0]
    ): PromiseInterface
    {
        return $this->getLengthOfStayPricesAsyncWithHttpInfo($id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation getLengthOfStayPricesAsyncWithHttpInfo
     *
     * Read back the length-of-stay prices Repull sent (beta)
     *
     * @param  int $id Listing ID (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getLengthOfStayPrices'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getLengthOfStayPricesAsyncWithHttpInfo(
        int $id,
        string $contentType = self::contentTypes['getLengthOfStayPrices'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\GetLengthOfStayPrices200Response';
        $request = $this->getLengthOfStayPricesRequest($id, $contentType);

        return $this->client
            ->sendAsync($request, $this->createHttpClientOption())
            ->then(
                function ($response) use ($returnType) {
                    if (in_array($returnType, ['\SplFileObject', '\Psr\Http\Message\StreamInterface'])) {
                        $content = $response->getBody(); //stream goes to serializer
                    } else {
                        $content = (string) $response->getBody();
                        if ($returnType !== 'string') {
                            $content = json_decode($content);
                        }
                    }

                    return [
                        ObjectSerializer::deserialize($content, $returnType, []),
                        $response->getStatusCode(),
                        $response->getHeaders()
                    ];
                },
                function ($exception) {
                    $response = $exception->getResponse();
                    $statusCode = $response->getStatusCode();
                    throw new ApiException(
                        sprintf(
                            '[%d] Error connecting to the API (%s)',
                            $statusCode,
                            $exception->getRequest()->getUri()
                        ),
                        $statusCode,
                        $response->getHeaders(),
                        (string) $response->getBody()
                    );
                }
            );
    }

    /**
     * Create request for operation 'getLengthOfStayPrices'
     *
     * @param  int $id Listing ID (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getLengthOfStayPrices'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function getLengthOfStayPricesRequest(
        int $id,
        string $contentType = self::contentTypes['getLengthOfStayPrices'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling getLengthOfStayPrices'
            );
        }


        $resourcePath = '/v1/listings/{id}/pricing/length-of-stay/prices';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;



        // path params
        if ($id !== null) {
            $resourcePath = str_replace(
                '{id}',
                ObjectSerializer::toPathValue($id),
                $resourcePath
            );
        }


        $headers = $this->headerSelector->selectHeaders(
            ['application/json', ],
            $contentType,
            $multipart
        );

        // for model (json/xml)
        if (count($formParams) > 0) {
            if ($multipart) {
                $multipartContents = [];
                foreach ($formParams as $formParamName => $formParamValue) {
                    $formParamValueItems = is_array($formParamValue) ? $formParamValue : [$formParamValue];
                    foreach ($formParamValueItems as $formParamValueItem) {
                        $multipartContents[] = [
                            'name' => $formParamName,
                            'contents' => $formParamValueItem
                        ];
                    }
                }
                // for HTTP post (form)
                $httpBody = new MultipartStream($multipartContents);

            } elseif (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the form parameters
                $httpBody = \GuzzleHttp\Utils::jsonEncode($formParams);
            } else {
                // for HTTP post (form)
                $httpBody = ObjectSerializer::buildQuery($formParams);
            }
        }

        // this endpoint requires Bearer (API Key) authentication (access token)
        if (!empty($this->config->getAccessToken())) {
            $headers['Authorization'] = 'Bearer ' . $this->config->getAccessToken();
        }

        $defaultHeaders = [];
        if ($this->config->getUserAgent()) {
            $defaultHeaders['User-Agent'] = $this->config->getUserAgent();
        }

        $headers = array_merge(
            $defaultHeaders,
            $headerParams,
            $headers
        );

        $operationHost = $this->config->getHost();
        $query = ObjectSerializer::buildQuery($queryParams);
        return new Request(
            'GET',
            $operationHost . $resourcePath . ($query ? "?{$query}" : ''),
            $headers,
            $httpBody
        );
    }

    /**
     * Operation getListingPricing
     *
     * Get pricing recommendations
     *
     * @param  int $id Listing ID (required)
     * @param  \DateTime|null $start_date Inclusive start of the calendar window. Defaults to today. (optional)
     * @param  \DateTime|null $end_date Inclusive end of the calendar window. Defaults to today + 90 days. (optional)
     * @param  string|null $type &#x60;recommendations&#x60; (default): the pricing recommendations below. &#x60;seasonal_rules&#x60;: the Airbnb seasonal rule groups applied to the listing, read from Airbnb — &#x60;{ listingId, type, pricingModel, account, data }&#x60; with Airbnb&#39;s timeline in &#x60;data&#x60;. Guide: https://repull.dev/docs/channels/airbnb/seasonal-rule-groups (optional, default to 'recommendations')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getListingPricing'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\GetListingPricing200Response|\Repull\Model\Error|null
     */
    public function getListingPricing(
        int $id,
        ?\DateTime $start_date = null,
        ?\DateTime $end_date = null,
        ?string $type = 'recommendations',
        string $contentType = self::contentTypes['getListingPricing'][0]
    ): \Repull\Model\GetListingPricing200Response|\Repull\Model\Error|null
    {
        list($response) = $this->getListingPricingWithHttpInfo($id, $start_date, $end_date, $type, $contentType);
        return $response;
    }

    /**
     * Operation getListingPricingWithHttpInfo
     *
     * Get pricing recommendations
     *
     * @param  int $id Listing ID (required)
     * @param  \DateTime|null $start_date Inclusive start of the calendar window. Defaults to today. (optional)
     * @param  \DateTime|null $end_date Inclusive end of the calendar window. Defaults to today + 90 days. (optional)
     * @param  string|null $type &#x60;recommendations&#x60; (default): the pricing recommendations below. &#x60;seasonal_rules&#x60;: the Airbnb seasonal rule groups applied to the listing, read from Airbnb — &#x60;{ listingId, type, pricingModel, account, data }&#x60; with Airbnb&#39;s timeline in &#x60;data&#x60;. Guide: https://repull.dev/docs/channels/airbnb/seasonal-rule-groups (optional, default to 'recommendations')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getListingPricing'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\GetListingPricing200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function getListingPricingWithHttpInfo(
        int $id,
        ?\DateTime $start_date = null,
        ?\DateTime $end_date = null,
        ?string $type = 'recommendations',
        string $contentType = self::contentTypes['getListingPricing'][0]
    ): array
    {
        $request = $this->getListingPricingRequest($id, $start_date, $end_date, $type, $contentType);

        try {
            $options = $this->createHttpClientOption();
            try {
                $response = $this->client->send($request, $options);
            } catch (RequestException $e) {
                throw new ApiException(
                    "[{$e->getCode()}] {$e->getMessage()}",
                    (int) $e->getCode(),
                    $e->getResponse() ? $e->getResponse()->getHeaders() : null,
                    $e->getResponse() ? (string) $e->getResponse()->getBody() : null
                );
            } catch (ConnectException $e) {
                throw new ApiException(
                    "[{$e->getCode()}] {$e->getMessage()}",
                    (int) $e->getCode(),
                    null,
                    null
                );
            }

            $statusCode = $response->getStatusCode();

            switch($statusCode) {
                case 200:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\GetListingPricing200Response',
                        $request,
                        $response,
                    );
                case 400:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 401:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 403:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
            }
            

            if ($statusCode < 200 || $statusCode > 299) {
                throw new ApiException(
                    sprintf(
                        '[%d] Error connecting to the API (%s)',
                        $statusCode,
                        (string) $request->getUri()
                    ),
                    $statusCode,
                    $response->getHeaders(),
                    (string) $response->getBody()
                );
            }

            return $this->handleResponseWithDataType(
                '\Repull\Model\GetListingPricing200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\GetListingPricing200Response',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 400:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 401:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 403:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation getListingPricingAsync
     *
     * Get pricing recommendations
     *
     * @param  int $id Listing ID (required)
     * @param  \DateTime|null $start_date Inclusive start of the calendar window. Defaults to today. (optional)
     * @param  \DateTime|null $end_date Inclusive end of the calendar window. Defaults to today + 90 days. (optional)
     * @param  string|null $type &#x60;recommendations&#x60; (default): the pricing recommendations below. &#x60;seasonal_rules&#x60;: the Airbnb seasonal rule groups applied to the listing, read from Airbnb — &#x60;{ listingId, type, pricingModel, account, data }&#x60; with Airbnb&#39;s timeline in &#x60;data&#x60;. Guide: https://repull.dev/docs/channels/airbnb/seasonal-rule-groups (optional, default to 'recommendations')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getListingPricing'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getListingPricingAsync(
        int $id,
        ?\DateTime $start_date = null,
        ?\DateTime $end_date = null,
        ?string $type = 'recommendations',
        string $contentType = self::contentTypes['getListingPricing'][0]
    ): PromiseInterface
    {
        return $this->getListingPricingAsyncWithHttpInfo($id, $start_date, $end_date, $type, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation getListingPricingAsyncWithHttpInfo
     *
     * Get pricing recommendations
     *
     * @param  int $id Listing ID (required)
     * @param  \DateTime|null $start_date Inclusive start of the calendar window. Defaults to today. (optional)
     * @param  \DateTime|null $end_date Inclusive end of the calendar window. Defaults to today + 90 days. (optional)
     * @param  string|null $type &#x60;recommendations&#x60; (default): the pricing recommendations below. &#x60;seasonal_rules&#x60;: the Airbnb seasonal rule groups applied to the listing, read from Airbnb — &#x60;{ listingId, type, pricingModel, account, data }&#x60; with Airbnb&#39;s timeline in &#x60;data&#x60;. Guide: https://repull.dev/docs/channels/airbnb/seasonal-rule-groups (optional, default to 'recommendations')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getListingPricing'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getListingPricingAsyncWithHttpInfo(
        int $id,
        ?\DateTime $start_date = null,
        ?\DateTime $end_date = null,
        ?string $type = 'recommendations',
        string $contentType = self::contentTypes['getListingPricing'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\GetListingPricing200Response';
        $request = $this->getListingPricingRequest($id, $start_date, $end_date, $type, $contentType);

        return $this->client
            ->sendAsync($request, $this->createHttpClientOption())
            ->then(
                function ($response) use ($returnType) {
                    if (in_array($returnType, ['\SplFileObject', '\Psr\Http\Message\StreamInterface'])) {
                        $content = $response->getBody(); //stream goes to serializer
                    } else {
                        $content = (string) $response->getBody();
                        if ($returnType !== 'string') {
                            $content = json_decode($content);
                        }
                    }

                    return [
                        ObjectSerializer::deserialize($content, $returnType, []),
                        $response->getStatusCode(),
                        $response->getHeaders()
                    ];
                },
                function ($exception) {
                    $response = $exception->getResponse();
                    $statusCode = $response->getStatusCode();
                    throw new ApiException(
                        sprintf(
                            '[%d] Error connecting to the API (%s)',
                            $statusCode,
                            $exception->getRequest()->getUri()
                        ),
                        $statusCode,
                        $response->getHeaders(),
                        (string) $response->getBody()
                    );
                }
            );
    }

    /**
     * Create request for operation 'getListingPricing'
     *
     * @param  int $id Listing ID (required)
     * @param  \DateTime|null $start_date Inclusive start of the calendar window. Defaults to today. (optional)
     * @param  \DateTime|null $end_date Inclusive end of the calendar window. Defaults to today + 90 days. (optional)
     * @param  string|null $type &#x60;recommendations&#x60; (default): the pricing recommendations below. &#x60;seasonal_rules&#x60;: the Airbnb seasonal rule groups applied to the listing, read from Airbnb — &#x60;{ listingId, type, pricingModel, account, data }&#x60; with Airbnb&#39;s timeline in &#x60;data&#x60;. Guide: https://repull.dev/docs/channels/airbnb/seasonal-rule-groups (optional, default to 'recommendations')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getListingPricing'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function getListingPricingRequest(
        int $id,
        ?\DateTime $start_date = null,
        ?\DateTime $end_date = null,
        ?string $type = 'recommendations',
        string $contentType = self::contentTypes['getListingPricing'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling getListingPricing'
            );
        }





        $resourcePath = '/v1/listings/{id}/pricing';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $start_date,
            'startDate', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            'date' // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $end_date,
            'endDate', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            'date' // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $type,
            'type', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);


        // path params
        if ($id !== null) {
            $resourcePath = str_replace(
                '{id}',
                ObjectSerializer::toPathValue($id),
                $resourcePath
            );
        }


        $headers = $this->headerSelector->selectHeaders(
            ['application/json', ],
            $contentType,
            $multipart
        );

        // for model (json/xml)
        if (count($formParams) > 0) {
            if ($multipart) {
                $multipartContents = [];
                foreach ($formParams as $formParamName => $formParamValue) {
                    $formParamValueItems = is_array($formParamValue) ? $formParamValue : [$formParamValue];
                    foreach ($formParamValueItems as $formParamValueItem) {
                        $multipartContents[] = [
                            'name' => $formParamName,
                            'contents' => $formParamValueItem
                        ];
                    }
                }
                // for HTTP post (form)
                $httpBody = new MultipartStream($multipartContents);

            } elseif (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the form parameters
                $httpBody = \GuzzleHttp\Utils::jsonEncode($formParams);
            } else {
                // for HTTP post (form)
                $httpBody = ObjectSerializer::buildQuery($formParams);
            }
        }

        // this endpoint requires Bearer (API Key) authentication (access token)
        if (!empty($this->config->getAccessToken())) {
            $headers['Authorization'] = 'Bearer ' . $this->config->getAccessToken();
        }

        $defaultHeaders = [];
        if ($this->config->getUserAgent()) {
            $defaultHeaders['User-Agent'] = $this->config->getUserAgent();
        }

        $headers = array_merge(
            $defaultHeaders,
            $headerParams,
            $headers
        );

        $operationHost = $this->config->getHost();
        $query = ObjectSerializer::buildQuery($queryParams);
        return new Request(
            'GET',
            $operationHost . $resourcePath . ($query ? "?{$query}" : ''),
            $headers,
            $httpBody
        );
    }

    /**
     * Operation getListingPricingHistory
     *
     * Pricing recommendation audit trail
     *
     * @param  int $id id (required)
     * @param  \DateTime|null $start_date Inclusive. Defaults to today - 90 days. (optional)
     * @param  \DateTime|null $end_date Inclusive. Defaults to today + 90 days. (optional)
     * @param  int|null $limit limit (optional, default to 100)
     * @param  string|null $cursor Opaque cursor returned in the previous response&#39;s &#x60;pagination.nextCursor&#x60;. Omit to fetch the first page. (optional)
     * @param  int|null $offset First-class alias for cursor-based pagination. Mutually exclusive with &#x60;cursor&#x60; — passing both returns 422. Accepts integers in &#x60;[0, 10000]&#x60;; deeper walks must use &#x60;cursor&#x60; (constant per-page cost). The response always includes &#x60;pagination.nextCursor&#x60; so consumers can switch from offset → cursor mid-walk for deep pagination without re-keying. (optional, default to 0)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getListingPricingHistory'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\ListingPricingHistoryResponse|\Repull\Model\Error
     */
    public function getListingPricingHistory(
        int $id,
        ?\DateTime $start_date = null,
        ?\DateTime $end_date = null,
        ?int $limit = 100,
        ?string $cursor = null,
        ?int $offset = 0,
        string $contentType = self::contentTypes['getListingPricingHistory'][0]
    ): \Repull\Model\ListingPricingHistoryResponse|\Repull\Model\Error
    {
        list($response) = $this->getListingPricingHistoryWithHttpInfo($id, $start_date, $end_date, $limit, $cursor, $offset, $contentType);
        return $response;
    }

    /**
     * Operation getListingPricingHistoryWithHttpInfo
     *
     * Pricing recommendation audit trail
     *
     * @param  int $id (required)
     * @param  \DateTime|null $start_date Inclusive. Defaults to today - 90 days. (optional)
     * @param  \DateTime|null $end_date Inclusive. Defaults to today + 90 days. (optional)
     * @param  int|null $limit (optional, default to 100)
     * @param  string|null $cursor Opaque cursor returned in the previous response&#39;s &#x60;pagination.nextCursor&#x60;. Omit to fetch the first page. (optional)
     * @param  int|null $offset First-class alias for cursor-based pagination. Mutually exclusive with &#x60;cursor&#x60; — passing both returns 422. Accepts integers in &#x60;[0, 10000]&#x60;; deeper walks must use &#x60;cursor&#x60; (constant per-page cost). The response always includes &#x60;pagination.nextCursor&#x60; so consumers can switch from offset → cursor mid-walk for deep pagination without re-keying. (optional, default to 0)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getListingPricingHistory'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\ListingPricingHistoryResponse|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function getListingPricingHistoryWithHttpInfo(
        int $id,
        ?\DateTime $start_date = null,
        ?\DateTime $end_date = null,
        ?int $limit = 100,
        ?string $cursor = null,
        ?int $offset = 0,
        string $contentType = self::contentTypes['getListingPricingHistory'][0]
    ): array
    {
        $request = $this->getListingPricingHistoryRequest($id, $start_date, $end_date, $limit, $cursor, $offset, $contentType);

        try {
            $options = $this->createHttpClientOption();
            try {
                $response = $this->client->send($request, $options);
            } catch (RequestException $e) {
                throw new ApiException(
                    "[{$e->getCode()}] {$e->getMessage()}",
                    (int) $e->getCode(),
                    $e->getResponse() ? $e->getResponse()->getHeaders() : null,
                    $e->getResponse() ? (string) $e->getResponse()->getBody() : null
                );
            } catch (ConnectException $e) {
                throw new ApiException(
                    "[{$e->getCode()}] {$e->getMessage()}",
                    (int) $e->getCode(),
                    null,
                    null
                );
            }

            $statusCode = $response->getStatusCode();

            switch($statusCode) {
                case 200:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\ListingPricingHistoryResponse',
                        $request,
                        $response,
                    );
                case 400:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 401:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 403:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 404:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 422:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 502:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
            }
            

            if ($statusCode < 200 || $statusCode > 299) {
                throw new ApiException(
                    sprintf(
                        '[%d] Error connecting to the API (%s)',
                        $statusCode,
                        (string) $request->getUri()
                    ),
                    $statusCode,
                    $response->getHeaders(),
                    (string) $response->getBody()
                );
            }

            return $this->handleResponseWithDataType(
                '\Repull\Model\ListingPricingHistoryResponse',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\ListingPricingHistoryResponse',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 400:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 401:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 403:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 404:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 422:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 502:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation getListingPricingHistoryAsync
     *
     * Pricing recommendation audit trail
     *
     * @param  int $id (required)
     * @param  \DateTime|null $start_date Inclusive. Defaults to today - 90 days. (optional)
     * @param  \DateTime|null $end_date Inclusive. Defaults to today + 90 days. (optional)
     * @param  int|null $limit (optional, default to 100)
     * @param  string|null $cursor Opaque cursor returned in the previous response&#39;s &#x60;pagination.nextCursor&#x60;. Omit to fetch the first page. (optional)
     * @param  int|null $offset First-class alias for cursor-based pagination. Mutually exclusive with &#x60;cursor&#x60; — passing both returns 422. Accepts integers in &#x60;[0, 10000]&#x60;; deeper walks must use &#x60;cursor&#x60; (constant per-page cost). The response always includes &#x60;pagination.nextCursor&#x60; so consumers can switch from offset → cursor mid-walk for deep pagination without re-keying. (optional, default to 0)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getListingPricingHistory'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getListingPricingHistoryAsync(
        int $id,
        ?\DateTime $start_date = null,
        ?\DateTime $end_date = null,
        ?int $limit = 100,
        ?string $cursor = null,
        ?int $offset = 0,
        string $contentType = self::contentTypes['getListingPricingHistory'][0]
    ): PromiseInterface
    {
        return $this->getListingPricingHistoryAsyncWithHttpInfo($id, $start_date, $end_date, $limit, $cursor, $offset, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation getListingPricingHistoryAsyncWithHttpInfo
     *
     * Pricing recommendation audit trail
     *
     * @param  int $id (required)
     * @param  \DateTime|null $start_date Inclusive. Defaults to today - 90 days. (optional)
     * @param  \DateTime|null $end_date Inclusive. Defaults to today + 90 days. (optional)
     * @param  int|null $limit (optional, default to 100)
     * @param  string|null $cursor Opaque cursor returned in the previous response&#39;s &#x60;pagination.nextCursor&#x60;. Omit to fetch the first page. (optional)
     * @param  int|null $offset First-class alias for cursor-based pagination. Mutually exclusive with &#x60;cursor&#x60; — passing both returns 422. Accepts integers in &#x60;[0, 10000]&#x60;; deeper walks must use &#x60;cursor&#x60; (constant per-page cost). The response always includes &#x60;pagination.nextCursor&#x60; so consumers can switch from offset → cursor mid-walk for deep pagination without re-keying. (optional, default to 0)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getListingPricingHistory'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getListingPricingHistoryAsyncWithHttpInfo(
        int $id,
        ?\DateTime $start_date = null,
        ?\DateTime $end_date = null,
        ?int $limit = 100,
        ?string $cursor = null,
        ?int $offset = 0,
        string $contentType = self::contentTypes['getListingPricingHistory'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\ListingPricingHistoryResponse';
        $request = $this->getListingPricingHistoryRequest($id, $start_date, $end_date, $limit, $cursor, $offset, $contentType);

        return $this->client
            ->sendAsync($request, $this->createHttpClientOption())
            ->then(
                function ($response) use ($returnType) {
                    if (in_array($returnType, ['\SplFileObject', '\Psr\Http\Message\StreamInterface'])) {
                        $content = $response->getBody(); //stream goes to serializer
                    } else {
                        $content = (string) $response->getBody();
                        if ($returnType !== 'string') {
                            $content = json_decode($content);
                        }
                    }

                    return [
                        ObjectSerializer::deserialize($content, $returnType, []),
                        $response->getStatusCode(),
                        $response->getHeaders()
                    ];
                },
                function ($exception) {
                    $response = $exception->getResponse();
                    $statusCode = $response->getStatusCode();
                    throw new ApiException(
                        sprintf(
                            '[%d] Error connecting to the API (%s)',
                            $statusCode,
                            $exception->getRequest()->getUri()
                        ),
                        $statusCode,
                        $response->getHeaders(),
                        (string) $response->getBody()
                    );
                }
            );
    }

    /**
     * Create request for operation 'getListingPricingHistory'
     *
     * @param  int $id (required)
     * @param  \DateTime|null $start_date Inclusive. Defaults to today - 90 days. (optional)
     * @param  \DateTime|null $end_date Inclusive. Defaults to today + 90 days. (optional)
     * @param  int|null $limit (optional, default to 100)
     * @param  string|null $cursor Opaque cursor returned in the previous response&#39;s &#x60;pagination.nextCursor&#x60;. Omit to fetch the first page. (optional)
     * @param  int|null $offset First-class alias for cursor-based pagination. Mutually exclusive with &#x60;cursor&#x60; — passing both returns 422. Accepts integers in &#x60;[0, 10000]&#x60;; deeper walks must use &#x60;cursor&#x60; (constant per-page cost). The response always includes &#x60;pagination.nextCursor&#x60; so consumers can switch from offset → cursor mid-walk for deep pagination without re-keying. (optional, default to 0)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getListingPricingHistory'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function getListingPricingHistoryRequest(
        int $id,
        ?\DateTime $start_date = null,
        ?\DateTime $end_date = null,
        ?int $limit = 100,
        ?string $cursor = null,
        ?int $offset = 0,
        string $contentType = self::contentTypes['getListingPricingHistory'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling getListingPricingHistory'
            );
        }



        if ($limit !== null && $limit > 500) {
            throw new InvalidArgumentException('invalid value for "$limit" when calling PricingApi.getListingPricingHistory, must be smaller than or equal to 500.');
        }
        if ($limit !== null && $limit < 1) {
            throw new InvalidArgumentException('invalid value for "$limit" when calling PricingApi.getListingPricingHistory, must be bigger than or equal to 1.');
        }
        

        if ($offset !== null && $offset > 10000) {
            throw new InvalidArgumentException('invalid value for "$offset" when calling PricingApi.getListingPricingHistory, must be smaller than or equal to 10000.');
        }
        if ($offset !== null && $offset < 0) {
            throw new InvalidArgumentException('invalid value for "$offset" when calling PricingApi.getListingPricingHistory, must be bigger than or equal to 0.');
        }
        

        $resourcePath = '/v1/listings/{id}/pricing/history';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $start_date,
            'startDate', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            'date' // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $end_date,
            'endDate', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            'date' // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $limit,
            'limit', // param base name
            'integer', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $cursor,
            'cursor', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $offset,
            'offset', // param base name
            'integer', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);


        // path params
        if ($id !== null) {
            $resourcePath = str_replace(
                '{id}',
                ObjectSerializer::toPathValue($id),
                $resourcePath
            );
        }


        $headers = $this->headerSelector->selectHeaders(
            ['application/json', ],
            $contentType,
            $multipart
        );

        // for model (json/xml)
        if (count($formParams) > 0) {
            if ($multipart) {
                $multipartContents = [];
                foreach ($formParams as $formParamName => $formParamValue) {
                    $formParamValueItems = is_array($formParamValue) ? $formParamValue : [$formParamValue];
                    foreach ($formParamValueItems as $formParamValueItem) {
                        $multipartContents[] = [
                            'name' => $formParamName,
                            'contents' => $formParamValueItem
                        ];
                    }
                }
                // for HTTP post (form)
                $httpBody = new MultipartStream($multipartContents);

            } elseif (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the form parameters
                $httpBody = \GuzzleHttp\Utils::jsonEncode($formParams);
            } else {
                // for HTTP post (form)
                $httpBody = ObjectSerializer::buildQuery($formParams);
            }
        }

        // this endpoint requires Bearer (API Key) authentication (access token)
        if (!empty($this->config->getAccessToken())) {
            $headers['Authorization'] = 'Bearer ' . $this->config->getAccessToken();
        }

        $defaultHeaders = [];
        if ($this->config->getUserAgent()) {
            $defaultHeaders['User-Agent'] = $this->config->getUserAgent();
        }

        $headers = array_merge(
            $defaultHeaders,
            $headerParams,
            $headers
        );

        $operationHost = $this->config->getHost();
        $query = ObjectSerializer::buildQuery($queryParams);
        return new Request(
            'GET',
            $operationHost . $resourcePath . ($query ? "?{$query}" : ''),
            $headers,
            $httpBody
        );
    }

    /**
     * Operation getListingPricingStrategy
     *
     * Get pricing strategy
     *
     * @param  int $id id (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getListingPricingStrategy'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\ListingPricingStrategy|\Repull\Model\Error
     */
    public function getListingPricingStrategy(
        int $id,
        string $contentType = self::contentTypes['getListingPricingStrategy'][0]
    ): \Repull\Model\ListingPricingStrategy|\Repull\Model\Error
    {
        list($response) = $this->getListingPricingStrategyWithHttpInfo($id, $contentType);
        return $response;
    }

    /**
     * Operation getListingPricingStrategyWithHttpInfo
     *
     * Get pricing strategy
     *
     * @param  int $id (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getListingPricingStrategy'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\ListingPricingStrategy|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function getListingPricingStrategyWithHttpInfo(
        int $id,
        string $contentType = self::contentTypes['getListingPricingStrategy'][0]
    ): array
    {
        $request = $this->getListingPricingStrategyRequest($id, $contentType);

        try {
            $options = $this->createHttpClientOption();
            try {
                $response = $this->client->send($request, $options);
            } catch (RequestException $e) {
                throw new ApiException(
                    "[{$e->getCode()}] {$e->getMessage()}",
                    (int) $e->getCode(),
                    $e->getResponse() ? $e->getResponse()->getHeaders() : null,
                    $e->getResponse() ? (string) $e->getResponse()->getBody() : null
                );
            } catch (ConnectException $e) {
                throw new ApiException(
                    "[{$e->getCode()}] {$e->getMessage()}",
                    (int) $e->getCode(),
                    null,
                    null
                );
            }

            $statusCode = $response->getStatusCode();

            switch($statusCode) {
                case 200:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\ListingPricingStrategy',
                        $request,
                        $response,
                    );
                case 401:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 403:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 404:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
            }
            

            if ($statusCode < 200 || $statusCode > 299) {
                throw new ApiException(
                    sprintf(
                        '[%d] Error connecting to the API (%s)',
                        $statusCode,
                        (string) $request->getUri()
                    ),
                    $statusCode,
                    $response->getHeaders(),
                    (string) $response->getBody()
                );
            }

            return $this->handleResponseWithDataType(
                '\Repull\Model\ListingPricingStrategy',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\ListingPricingStrategy',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 401:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 403:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 404:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation getListingPricingStrategyAsync
     *
     * Get pricing strategy
     *
     * @param  int $id (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getListingPricingStrategy'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getListingPricingStrategyAsync(
        int $id,
        string $contentType = self::contentTypes['getListingPricingStrategy'][0]
    ): PromiseInterface
    {
        return $this->getListingPricingStrategyAsyncWithHttpInfo($id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation getListingPricingStrategyAsyncWithHttpInfo
     *
     * Get pricing strategy
     *
     * @param  int $id (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getListingPricingStrategy'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getListingPricingStrategyAsyncWithHttpInfo(
        int $id,
        string $contentType = self::contentTypes['getListingPricingStrategy'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\ListingPricingStrategy';
        $request = $this->getListingPricingStrategyRequest($id, $contentType);

        return $this->client
            ->sendAsync($request, $this->createHttpClientOption())
            ->then(
                function ($response) use ($returnType) {
                    if (in_array($returnType, ['\SplFileObject', '\Psr\Http\Message\StreamInterface'])) {
                        $content = $response->getBody(); //stream goes to serializer
                    } else {
                        $content = (string) $response->getBody();
                        if ($returnType !== 'string') {
                            $content = json_decode($content);
                        }
                    }

                    return [
                        ObjectSerializer::deserialize($content, $returnType, []),
                        $response->getStatusCode(),
                        $response->getHeaders()
                    ];
                },
                function ($exception) {
                    $response = $exception->getResponse();
                    $statusCode = $response->getStatusCode();
                    throw new ApiException(
                        sprintf(
                            '[%d] Error connecting to the API (%s)',
                            $statusCode,
                            $exception->getRequest()->getUri()
                        ),
                        $statusCode,
                        $response->getHeaders(),
                        (string) $response->getBody()
                    );
                }
            );
    }

    /**
     * Create request for operation 'getListingPricingStrategy'
     *
     * @param  int $id (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getListingPricingStrategy'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function getListingPricingStrategyRequest(
        int $id,
        string $contentType = self::contentTypes['getListingPricingStrategy'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling getListingPricingStrategy'
            );
        }


        $resourcePath = '/v1/listings/{id}/pricing/strategy';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;



        // path params
        if ($id !== null) {
            $resourcePath = str_replace(
                '{id}',
                ObjectSerializer::toPathValue($id),
                $resourcePath
            );
        }


        $headers = $this->headerSelector->selectHeaders(
            ['application/json', ],
            $contentType,
            $multipart
        );

        // for model (json/xml)
        if (count($formParams) > 0) {
            if ($multipart) {
                $multipartContents = [];
                foreach ($formParams as $formParamName => $formParamValue) {
                    $formParamValueItems = is_array($formParamValue) ? $formParamValue : [$formParamValue];
                    foreach ($formParamValueItems as $formParamValueItem) {
                        $multipartContents[] = [
                            'name' => $formParamName,
                            'contents' => $formParamValueItem
                        ];
                    }
                }
                // for HTTP post (form)
                $httpBody = new MultipartStream($multipartContents);

            } elseif (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the form parameters
                $httpBody = \GuzzleHttp\Utils::jsonEncode($formParams);
            } else {
                // for HTTP post (form)
                $httpBody = ObjectSerializer::buildQuery($formParams);
            }
        }

        // this endpoint requires Bearer (API Key) authentication (access token)
        if (!empty($this->config->getAccessToken())) {
            $headers['Authorization'] = 'Bearer ' . $this->config->getAccessToken();
        }

        $defaultHeaders = [];
        if ($this->config->getUserAgent()) {
            $defaultHeaders['User-Agent'] = $this->config->getUserAgent();
        }

        $headers = array_merge(
            $defaultHeaders,
            $headerParams,
            $headers
        );

        $operationHost = $this->config->getHost();
        $query = ObjectSerializer::buildQuery($queryParams);
        return new Request(
            'GET',
            $operationHost . $resourcePath . ($query ? "?{$query}" : ''),
            $headers,
            $httpBody
        );
    }

    /**
     * Operation getSeasonalRuleGroup
     *
     * Get a seasonal rule group
     *
     * @param  string $id Airbnb&#39;s rule group id. (required)
     * @param  string|null $account The Airbnb account (&#x60;airbnb:&lt;host id&gt;&#x60;, the &#x60;externalAccountId&#x60; of &#x60;GET /v1/connect/airbnb&#x60;). Rule groups belong to an Airbnb account, not a listing. Optional when the workspace has one connected Airbnb account. (optional)
     * @param  string|null $pricing_model Airbnb keeps separate groups for listings on Standard pricing (&#x60;standard&#x60;) and on LOS records (&#x60;los&#x60;). (optional, default to 'standard')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getSeasonalRuleGroup'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\ListSeasonalRuleGroups200Response|\Repull\Model\Error
     */
    public function getSeasonalRuleGroup(
        string $id,
        ?string $account = null,
        ?string $pricing_model = 'standard',
        string $contentType = self::contentTypes['getSeasonalRuleGroup'][0]
    ): \Repull\Model\ListSeasonalRuleGroups200Response|\Repull\Model\Error
    {
        list($response) = $this->getSeasonalRuleGroupWithHttpInfo($id, $account, $pricing_model, $contentType);
        return $response;
    }

    /**
     * Operation getSeasonalRuleGroupWithHttpInfo
     *
     * Get a seasonal rule group
     *
     * @param  string $id Airbnb&#39;s rule group id. (required)
     * @param  string|null $account The Airbnb account (&#x60;airbnb:&lt;host id&gt;&#x60;, the &#x60;externalAccountId&#x60; of &#x60;GET /v1/connect/airbnb&#x60;). Rule groups belong to an Airbnb account, not a listing. Optional when the workspace has one connected Airbnb account. (optional)
     * @param  string|null $pricing_model Airbnb keeps separate groups for listings on Standard pricing (&#x60;standard&#x60;) and on LOS records (&#x60;los&#x60;). (optional, default to 'standard')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getSeasonalRuleGroup'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\ListSeasonalRuleGroups200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function getSeasonalRuleGroupWithHttpInfo(
        string $id,
        ?string $account = null,
        ?string $pricing_model = 'standard',
        string $contentType = self::contentTypes['getSeasonalRuleGroup'][0]
    ): array
    {
        $request = $this->getSeasonalRuleGroupRequest($id, $account, $pricing_model, $contentType);

        try {
            $options = $this->createHttpClientOption();
            try {
                $response = $this->client->send($request, $options);
            } catch (RequestException $e) {
                throw new ApiException(
                    "[{$e->getCode()}] {$e->getMessage()}",
                    (int) $e->getCode(),
                    $e->getResponse() ? $e->getResponse()->getHeaders() : null,
                    $e->getResponse() ? (string) $e->getResponse()->getBody() : null
                );
            } catch (ConnectException $e) {
                throw new ApiException(
                    "[{$e->getCode()}] {$e->getMessage()}",
                    (int) $e->getCode(),
                    null,
                    null
                );
            }

            $statusCode = $response->getStatusCode();

            switch($statusCode) {
                case 200:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\ListSeasonalRuleGroups200Response',
                        $request,
                        $response,
                    );
                case 401:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 403:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 404:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 422:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 429:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 502:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
            }
            

            if ($statusCode < 200 || $statusCode > 299) {
                throw new ApiException(
                    sprintf(
                        '[%d] Error connecting to the API (%s)',
                        $statusCode,
                        (string) $request->getUri()
                    ),
                    $statusCode,
                    $response->getHeaders(),
                    (string) $response->getBody()
                );
            }

            return $this->handleResponseWithDataType(
                '\Repull\Model\ListSeasonalRuleGroups200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\ListSeasonalRuleGroups200Response',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 401:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 403:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 404:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 422:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 429:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 502:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation getSeasonalRuleGroupAsync
     *
     * Get a seasonal rule group
     *
     * @param  string $id Airbnb&#39;s rule group id. (required)
     * @param  string|null $account The Airbnb account (&#x60;airbnb:&lt;host id&gt;&#x60;, the &#x60;externalAccountId&#x60; of &#x60;GET /v1/connect/airbnb&#x60;). Rule groups belong to an Airbnb account, not a listing. Optional when the workspace has one connected Airbnb account. (optional)
     * @param  string|null $pricing_model Airbnb keeps separate groups for listings on Standard pricing (&#x60;standard&#x60;) and on LOS records (&#x60;los&#x60;). (optional, default to 'standard')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getSeasonalRuleGroup'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getSeasonalRuleGroupAsync(
        string $id,
        ?string $account = null,
        ?string $pricing_model = 'standard',
        string $contentType = self::contentTypes['getSeasonalRuleGroup'][0]
    ): PromiseInterface
    {
        return $this->getSeasonalRuleGroupAsyncWithHttpInfo($id, $account, $pricing_model, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation getSeasonalRuleGroupAsyncWithHttpInfo
     *
     * Get a seasonal rule group
     *
     * @param  string $id Airbnb&#39;s rule group id. (required)
     * @param  string|null $account The Airbnb account (&#x60;airbnb:&lt;host id&gt;&#x60;, the &#x60;externalAccountId&#x60; of &#x60;GET /v1/connect/airbnb&#x60;). Rule groups belong to an Airbnb account, not a listing. Optional when the workspace has one connected Airbnb account. (optional)
     * @param  string|null $pricing_model Airbnb keeps separate groups for listings on Standard pricing (&#x60;standard&#x60;) and on LOS records (&#x60;los&#x60;). (optional, default to 'standard')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getSeasonalRuleGroup'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getSeasonalRuleGroupAsyncWithHttpInfo(
        string $id,
        ?string $account = null,
        ?string $pricing_model = 'standard',
        string $contentType = self::contentTypes['getSeasonalRuleGroup'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\ListSeasonalRuleGroups200Response';
        $request = $this->getSeasonalRuleGroupRequest($id, $account, $pricing_model, $contentType);

        return $this->client
            ->sendAsync($request, $this->createHttpClientOption())
            ->then(
                function ($response) use ($returnType) {
                    if (in_array($returnType, ['\SplFileObject', '\Psr\Http\Message\StreamInterface'])) {
                        $content = $response->getBody(); //stream goes to serializer
                    } else {
                        $content = (string) $response->getBody();
                        if ($returnType !== 'string') {
                            $content = json_decode($content);
                        }
                    }

                    return [
                        ObjectSerializer::deserialize($content, $returnType, []),
                        $response->getStatusCode(),
                        $response->getHeaders()
                    ];
                },
                function ($exception) {
                    $response = $exception->getResponse();
                    $statusCode = $response->getStatusCode();
                    throw new ApiException(
                        sprintf(
                            '[%d] Error connecting to the API (%s)',
                            $statusCode,
                            $exception->getRequest()->getUri()
                        ),
                        $statusCode,
                        $response->getHeaders(),
                        (string) $response->getBody()
                    );
                }
            );
    }

    /**
     * Create request for operation 'getSeasonalRuleGroup'
     *
     * @param  string $id Airbnb&#39;s rule group id. (required)
     * @param  string|null $account The Airbnb account (&#x60;airbnb:&lt;host id&gt;&#x60;, the &#x60;externalAccountId&#x60; of &#x60;GET /v1/connect/airbnb&#x60;). Rule groups belong to an Airbnb account, not a listing. Optional when the workspace has one connected Airbnb account. (optional)
     * @param  string|null $pricing_model Airbnb keeps separate groups for listings on Standard pricing (&#x60;standard&#x60;) and on LOS records (&#x60;los&#x60;). (optional, default to 'standard')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getSeasonalRuleGroup'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function getSeasonalRuleGroupRequest(
        string $id,
        ?string $account = null,
        ?string $pricing_model = 'standard',
        string $contentType = self::contentTypes['getSeasonalRuleGroup'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling getSeasonalRuleGroup'
            );
        }




        $resourcePath = '/v1/pricing/seasonal-rule-groups/{id}';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $account,
            'account', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $pricing_model,
            'pricingModel', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);


        // path params
        if ($id !== null) {
            $resourcePath = str_replace(
                '{id}',
                ObjectSerializer::toPathValue($id),
                $resourcePath
            );
        }


        $headers = $this->headerSelector->selectHeaders(
            ['application/json', ],
            $contentType,
            $multipart
        );

        // for model (json/xml)
        if (count($formParams) > 0) {
            if ($multipart) {
                $multipartContents = [];
                foreach ($formParams as $formParamName => $formParamValue) {
                    $formParamValueItems = is_array($formParamValue) ? $formParamValue : [$formParamValue];
                    foreach ($formParamValueItems as $formParamValueItem) {
                        $multipartContents[] = [
                            'name' => $formParamName,
                            'contents' => $formParamValueItem
                        ];
                    }
                }
                // for HTTP post (form)
                $httpBody = new MultipartStream($multipartContents);

            } elseif (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the form parameters
                $httpBody = \GuzzleHttp\Utils::jsonEncode($formParams);
            } else {
                // for HTTP post (form)
                $httpBody = ObjectSerializer::buildQuery($formParams);
            }
        }

        // this endpoint requires Bearer (API Key) authentication (access token)
        if (!empty($this->config->getAccessToken())) {
            $headers['Authorization'] = 'Bearer ' . $this->config->getAccessToken();
        }

        $defaultHeaders = [];
        if ($this->config->getUserAgent()) {
            $defaultHeaders['User-Agent'] = $this->config->getUserAgent();
        }

        $headers = array_merge(
            $defaultHeaders,
            $headerParams,
            $headers
        );

        $operationHost = $this->config->getHost();
        $query = ObjectSerializer::buildQuery($queryParams);
        return new Request(
            'GET',
            $operationHost . $resourcePath . ($query ? "?{$query}" : ''),
            $headers,
            $httpBody
        );
    }

    /**
     * Operation listSeasonalRuleGroups
     *
     * List seasonal rule groups
     *
     * @param  string|null $account The Airbnb account (&#x60;airbnb:&lt;host id&gt;&#x60;, the &#x60;externalAccountId&#x60; of &#x60;GET /v1/connect/airbnb&#x60;). Rule groups belong to an Airbnb account, not a listing. Optional when the workspace has one connected Airbnb account. (optional)
     * @param  string|null $pricing_model Airbnb keeps separate groups for listings on Standard pricing (&#x60;standard&#x60;) and on LOS records (&#x60;los&#x60;). (optional, default to 'standard')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listSeasonalRuleGroups'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\ListSeasonalRuleGroups200Response|\Repull\Model\Error
     */
    public function listSeasonalRuleGroups(
        ?string $account = null,
        ?string $pricing_model = 'standard',
        string $contentType = self::contentTypes['listSeasonalRuleGroups'][0]
    ): \Repull\Model\ListSeasonalRuleGroups200Response|\Repull\Model\Error
    {
        list($response) = $this->listSeasonalRuleGroupsWithHttpInfo($account, $pricing_model, $contentType);
        return $response;
    }

    /**
     * Operation listSeasonalRuleGroupsWithHttpInfo
     *
     * List seasonal rule groups
     *
     * @param  string|null $account The Airbnb account (&#x60;airbnb:&lt;host id&gt;&#x60;, the &#x60;externalAccountId&#x60; of &#x60;GET /v1/connect/airbnb&#x60;). Rule groups belong to an Airbnb account, not a listing. Optional when the workspace has one connected Airbnb account. (optional)
     * @param  string|null $pricing_model Airbnb keeps separate groups for listings on Standard pricing (&#x60;standard&#x60;) and on LOS records (&#x60;los&#x60;). (optional, default to 'standard')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listSeasonalRuleGroups'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\ListSeasonalRuleGroups200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function listSeasonalRuleGroupsWithHttpInfo(
        ?string $account = null,
        ?string $pricing_model = 'standard',
        string $contentType = self::contentTypes['listSeasonalRuleGroups'][0]
    ): array
    {
        $request = $this->listSeasonalRuleGroupsRequest($account, $pricing_model, $contentType);

        try {
            $options = $this->createHttpClientOption();
            try {
                $response = $this->client->send($request, $options);
            } catch (RequestException $e) {
                throw new ApiException(
                    "[{$e->getCode()}] {$e->getMessage()}",
                    (int) $e->getCode(),
                    $e->getResponse() ? $e->getResponse()->getHeaders() : null,
                    $e->getResponse() ? (string) $e->getResponse()->getBody() : null
                );
            } catch (ConnectException $e) {
                throw new ApiException(
                    "[{$e->getCode()}] {$e->getMessage()}",
                    (int) $e->getCode(),
                    null,
                    null
                );
            }

            $statusCode = $response->getStatusCode();

            switch($statusCode) {
                case 200:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\ListSeasonalRuleGroups200Response',
                        $request,
                        $response,
                    );
                case 401:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 403:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 404:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 422:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 429:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 502:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
            }
            

            if ($statusCode < 200 || $statusCode > 299) {
                throw new ApiException(
                    sprintf(
                        '[%d] Error connecting to the API (%s)',
                        $statusCode,
                        (string) $request->getUri()
                    ),
                    $statusCode,
                    $response->getHeaders(),
                    (string) $response->getBody()
                );
            }

            return $this->handleResponseWithDataType(
                '\Repull\Model\ListSeasonalRuleGroups200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\ListSeasonalRuleGroups200Response',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 401:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 403:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 404:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 422:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 429:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 502:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation listSeasonalRuleGroupsAsync
     *
     * List seasonal rule groups
     *
     * @param  string|null $account The Airbnb account (&#x60;airbnb:&lt;host id&gt;&#x60;, the &#x60;externalAccountId&#x60; of &#x60;GET /v1/connect/airbnb&#x60;). Rule groups belong to an Airbnb account, not a listing. Optional when the workspace has one connected Airbnb account. (optional)
     * @param  string|null $pricing_model Airbnb keeps separate groups for listings on Standard pricing (&#x60;standard&#x60;) and on LOS records (&#x60;los&#x60;). (optional, default to 'standard')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listSeasonalRuleGroups'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function listSeasonalRuleGroupsAsync(
        ?string $account = null,
        ?string $pricing_model = 'standard',
        string $contentType = self::contentTypes['listSeasonalRuleGroups'][0]
    ): PromiseInterface
    {
        return $this->listSeasonalRuleGroupsAsyncWithHttpInfo($account, $pricing_model, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation listSeasonalRuleGroupsAsyncWithHttpInfo
     *
     * List seasonal rule groups
     *
     * @param  string|null $account The Airbnb account (&#x60;airbnb:&lt;host id&gt;&#x60;, the &#x60;externalAccountId&#x60; of &#x60;GET /v1/connect/airbnb&#x60;). Rule groups belong to an Airbnb account, not a listing. Optional when the workspace has one connected Airbnb account. (optional)
     * @param  string|null $pricing_model Airbnb keeps separate groups for listings on Standard pricing (&#x60;standard&#x60;) and on LOS records (&#x60;los&#x60;). (optional, default to 'standard')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listSeasonalRuleGroups'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function listSeasonalRuleGroupsAsyncWithHttpInfo(
        ?string $account = null,
        ?string $pricing_model = 'standard',
        string $contentType = self::contentTypes['listSeasonalRuleGroups'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\ListSeasonalRuleGroups200Response';
        $request = $this->listSeasonalRuleGroupsRequest($account, $pricing_model, $contentType);

        return $this->client
            ->sendAsync($request, $this->createHttpClientOption())
            ->then(
                function ($response) use ($returnType) {
                    if (in_array($returnType, ['\SplFileObject', '\Psr\Http\Message\StreamInterface'])) {
                        $content = $response->getBody(); //stream goes to serializer
                    } else {
                        $content = (string) $response->getBody();
                        if ($returnType !== 'string') {
                            $content = json_decode($content);
                        }
                    }

                    return [
                        ObjectSerializer::deserialize($content, $returnType, []),
                        $response->getStatusCode(),
                        $response->getHeaders()
                    ];
                },
                function ($exception) {
                    $response = $exception->getResponse();
                    $statusCode = $response->getStatusCode();
                    throw new ApiException(
                        sprintf(
                            '[%d] Error connecting to the API (%s)',
                            $statusCode,
                            $exception->getRequest()->getUri()
                        ),
                        $statusCode,
                        $response->getHeaders(),
                        (string) $response->getBody()
                    );
                }
            );
    }

    /**
     * Create request for operation 'listSeasonalRuleGroups'
     *
     * @param  string|null $account The Airbnb account (&#x60;airbnb:&lt;host id&gt;&#x60;, the &#x60;externalAccountId&#x60; of &#x60;GET /v1/connect/airbnb&#x60;). Rule groups belong to an Airbnb account, not a listing. Optional when the workspace has one connected Airbnb account. (optional)
     * @param  string|null $pricing_model Airbnb keeps separate groups for listings on Standard pricing (&#x60;standard&#x60;) and on LOS records (&#x60;los&#x60;). (optional, default to 'standard')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listSeasonalRuleGroups'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function listSeasonalRuleGroupsRequest(
        ?string $account = null,
        ?string $pricing_model = 'standard',
        string $contentType = self::contentTypes['listSeasonalRuleGroups'][0]
    ): Request
    {




        $resourcePath = '/v1/pricing/seasonal-rule-groups';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $account,
            'account', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $pricing_model,
            'pricingModel', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);




        $headers = $this->headerSelector->selectHeaders(
            ['application/json', ],
            $contentType,
            $multipart
        );

        // for model (json/xml)
        if (count($formParams) > 0) {
            if ($multipart) {
                $multipartContents = [];
                foreach ($formParams as $formParamName => $formParamValue) {
                    $formParamValueItems = is_array($formParamValue) ? $formParamValue : [$formParamValue];
                    foreach ($formParamValueItems as $formParamValueItem) {
                        $multipartContents[] = [
                            'name' => $formParamName,
                            'contents' => $formParamValueItem
                        ];
                    }
                }
                // for HTTP post (form)
                $httpBody = new MultipartStream($multipartContents);

            } elseif (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the form parameters
                $httpBody = \GuzzleHttp\Utils::jsonEncode($formParams);
            } else {
                // for HTTP post (form)
                $httpBody = ObjectSerializer::buildQuery($formParams);
            }
        }

        // this endpoint requires Bearer (API Key) authentication (access token)
        if (!empty($this->config->getAccessToken())) {
            $headers['Authorization'] = 'Bearer ' . $this->config->getAccessToken();
        }

        $defaultHeaders = [];
        if ($this->config->getUserAgent()) {
            $defaultHeaders['User-Agent'] = $this->config->getUserAgent();
        }

        $headers = array_merge(
            $defaultHeaders,
            $headerParams,
            $headers
        );

        $operationHost = $this->config->getHost();
        $query = ObjectSerializer::buildQuery($queryParams);
        return new Request(
            'GET',
            $operationHost . $resourcePath . ($query ? "?{$query}" : ''),
            $headers,
            $httpBody
        );
    }

    /**
     * Operation replaceSeasonalRuleGroup
     *
     * Replace a seasonal rule group
     *
     * @param  string $id Airbnb&#39;s rule group id. (required)
     * @param  \Repull\Model\CreateSeasonalRuleGroupRequest $create_seasonal_rule_group_request create_seasonal_rule_group_request (required)
     * @param  string|null $account The Airbnb account (&#x60;airbnb:&lt;host id&gt;&#x60;, the &#x60;externalAccountId&#x60; of &#x60;GET /v1/connect/airbnb&#x60;). Rule groups belong to an Airbnb account, not a listing. Optional when the workspace has one connected Airbnb account. (optional)
     * @param  string|null $pricing_model Airbnb keeps separate groups for listings on Standard pricing (&#x60;standard&#x60;) and on LOS records (&#x60;los&#x60;). (optional, default to 'standard')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['replaceSeasonalRuleGroup'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\ListSeasonalRuleGroups200Response|\Repull\Model\Error
     */
    public function replaceSeasonalRuleGroup(
        string $id,
        \Repull\Model\CreateSeasonalRuleGroupRequest $create_seasonal_rule_group_request,
        ?string $account = null,
        ?string $pricing_model = 'standard',
        string $contentType = self::contentTypes['replaceSeasonalRuleGroup'][0]
    ): \Repull\Model\ListSeasonalRuleGroups200Response|\Repull\Model\Error
    {
        list($response) = $this->replaceSeasonalRuleGroupWithHttpInfo($id, $create_seasonal_rule_group_request, $account, $pricing_model, $contentType);
        return $response;
    }

    /**
     * Operation replaceSeasonalRuleGroupWithHttpInfo
     *
     * Replace a seasonal rule group
     *
     * @param  string $id Airbnb&#39;s rule group id. (required)
     * @param  \Repull\Model\CreateSeasonalRuleGroupRequest $create_seasonal_rule_group_request (required)
     * @param  string|null $account The Airbnb account (&#x60;airbnb:&lt;host id&gt;&#x60;, the &#x60;externalAccountId&#x60; of &#x60;GET /v1/connect/airbnb&#x60;). Rule groups belong to an Airbnb account, not a listing. Optional when the workspace has one connected Airbnb account. (optional)
     * @param  string|null $pricing_model Airbnb keeps separate groups for listings on Standard pricing (&#x60;standard&#x60;) and on LOS records (&#x60;los&#x60;). (optional, default to 'standard')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['replaceSeasonalRuleGroup'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\ListSeasonalRuleGroups200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function replaceSeasonalRuleGroupWithHttpInfo(
        string $id,
        \Repull\Model\CreateSeasonalRuleGroupRequest $create_seasonal_rule_group_request,
        ?string $account = null,
        ?string $pricing_model = 'standard',
        string $contentType = self::contentTypes['replaceSeasonalRuleGroup'][0]
    ): array
    {
        $request = $this->replaceSeasonalRuleGroupRequest($id, $create_seasonal_rule_group_request, $account, $pricing_model, $contentType);

        try {
            $options = $this->createHttpClientOption();
            try {
                $response = $this->client->send($request, $options);
            } catch (RequestException $e) {
                throw new ApiException(
                    "[{$e->getCode()}] {$e->getMessage()}",
                    (int) $e->getCode(),
                    $e->getResponse() ? $e->getResponse()->getHeaders() : null,
                    $e->getResponse() ? (string) $e->getResponse()->getBody() : null
                );
            } catch (ConnectException $e) {
                throw new ApiException(
                    "[{$e->getCode()}] {$e->getMessage()}",
                    (int) $e->getCode(),
                    null,
                    null
                );
            }

            $statusCode = $response->getStatusCode();

            switch($statusCode) {
                case 200:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\ListSeasonalRuleGroups200Response',
                        $request,
                        $response,
                    );
                case 401:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 403:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 404:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 422:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 429:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 502:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
            }
            

            if ($statusCode < 200 || $statusCode > 299) {
                throw new ApiException(
                    sprintf(
                        '[%d] Error connecting to the API (%s)',
                        $statusCode,
                        (string) $request->getUri()
                    ),
                    $statusCode,
                    $response->getHeaders(),
                    (string) $response->getBody()
                );
            }

            return $this->handleResponseWithDataType(
                '\Repull\Model\ListSeasonalRuleGroups200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\ListSeasonalRuleGroups200Response',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 401:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 403:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 404:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 422:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 429:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 502:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation replaceSeasonalRuleGroupAsync
     *
     * Replace a seasonal rule group
     *
     * @param  string $id Airbnb&#39;s rule group id. (required)
     * @param  \Repull\Model\CreateSeasonalRuleGroupRequest $create_seasonal_rule_group_request (required)
     * @param  string|null $account The Airbnb account (&#x60;airbnb:&lt;host id&gt;&#x60;, the &#x60;externalAccountId&#x60; of &#x60;GET /v1/connect/airbnb&#x60;). Rule groups belong to an Airbnb account, not a listing. Optional when the workspace has one connected Airbnb account. (optional)
     * @param  string|null $pricing_model Airbnb keeps separate groups for listings on Standard pricing (&#x60;standard&#x60;) and on LOS records (&#x60;los&#x60;). (optional, default to 'standard')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['replaceSeasonalRuleGroup'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function replaceSeasonalRuleGroupAsync(
        string $id,
        \Repull\Model\CreateSeasonalRuleGroupRequest $create_seasonal_rule_group_request,
        ?string $account = null,
        ?string $pricing_model = 'standard',
        string $contentType = self::contentTypes['replaceSeasonalRuleGroup'][0]
    ): PromiseInterface
    {
        return $this->replaceSeasonalRuleGroupAsyncWithHttpInfo($id, $create_seasonal_rule_group_request, $account, $pricing_model, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation replaceSeasonalRuleGroupAsyncWithHttpInfo
     *
     * Replace a seasonal rule group
     *
     * @param  string $id Airbnb&#39;s rule group id. (required)
     * @param  \Repull\Model\CreateSeasonalRuleGroupRequest $create_seasonal_rule_group_request (required)
     * @param  string|null $account The Airbnb account (&#x60;airbnb:&lt;host id&gt;&#x60;, the &#x60;externalAccountId&#x60; of &#x60;GET /v1/connect/airbnb&#x60;). Rule groups belong to an Airbnb account, not a listing. Optional when the workspace has one connected Airbnb account. (optional)
     * @param  string|null $pricing_model Airbnb keeps separate groups for listings on Standard pricing (&#x60;standard&#x60;) and on LOS records (&#x60;los&#x60;). (optional, default to 'standard')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['replaceSeasonalRuleGroup'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function replaceSeasonalRuleGroupAsyncWithHttpInfo(
        string $id,
        \Repull\Model\CreateSeasonalRuleGroupRequest $create_seasonal_rule_group_request,
        ?string $account = null,
        ?string $pricing_model = 'standard',
        string $contentType = self::contentTypes['replaceSeasonalRuleGroup'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\ListSeasonalRuleGroups200Response';
        $request = $this->replaceSeasonalRuleGroupRequest($id, $create_seasonal_rule_group_request, $account, $pricing_model, $contentType);

        return $this->client
            ->sendAsync($request, $this->createHttpClientOption())
            ->then(
                function ($response) use ($returnType) {
                    if (in_array($returnType, ['\SplFileObject', '\Psr\Http\Message\StreamInterface'])) {
                        $content = $response->getBody(); //stream goes to serializer
                    } else {
                        $content = (string) $response->getBody();
                        if ($returnType !== 'string') {
                            $content = json_decode($content);
                        }
                    }

                    return [
                        ObjectSerializer::deserialize($content, $returnType, []),
                        $response->getStatusCode(),
                        $response->getHeaders()
                    ];
                },
                function ($exception) {
                    $response = $exception->getResponse();
                    $statusCode = $response->getStatusCode();
                    throw new ApiException(
                        sprintf(
                            '[%d] Error connecting to the API (%s)',
                            $statusCode,
                            $exception->getRequest()->getUri()
                        ),
                        $statusCode,
                        $response->getHeaders(),
                        (string) $response->getBody()
                    );
                }
            );
    }

    /**
     * Create request for operation 'replaceSeasonalRuleGroup'
     *
     * @param  string $id Airbnb&#39;s rule group id. (required)
     * @param  \Repull\Model\CreateSeasonalRuleGroupRequest $create_seasonal_rule_group_request (required)
     * @param  string|null $account The Airbnb account (&#x60;airbnb:&lt;host id&gt;&#x60;, the &#x60;externalAccountId&#x60; of &#x60;GET /v1/connect/airbnb&#x60;). Rule groups belong to an Airbnb account, not a listing. Optional when the workspace has one connected Airbnb account. (optional)
     * @param  string|null $pricing_model Airbnb keeps separate groups for listings on Standard pricing (&#x60;standard&#x60;) and on LOS records (&#x60;los&#x60;). (optional, default to 'standard')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['replaceSeasonalRuleGroup'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function replaceSeasonalRuleGroupRequest(
        string $id,
        \Repull\Model\CreateSeasonalRuleGroupRequest $create_seasonal_rule_group_request,
        ?string $account = null,
        ?string $pricing_model = 'standard',
        string $contentType = self::contentTypes['replaceSeasonalRuleGroup'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling replaceSeasonalRuleGroup'
            );
        }

        // verify the required parameter 'create_seasonal_rule_group_request' is set
        if ($create_seasonal_rule_group_request === null || (is_array($create_seasonal_rule_group_request) && count($create_seasonal_rule_group_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $create_seasonal_rule_group_request when calling replaceSeasonalRuleGroup'
            );
        }




        $resourcePath = '/v1/pricing/seasonal-rule-groups/{id}';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $account,
            'account', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $pricing_model,
            'pricingModel', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);


        // path params
        if ($id !== null) {
            $resourcePath = str_replace(
                '{id}',
                ObjectSerializer::toPathValue($id),
                $resourcePath
            );
        }


        $headers = $this->headerSelector->selectHeaders(
            ['application/json', ],
            $contentType,
            $multipart
        );

        // for model (json/xml)
        if (isset($create_seasonal_rule_group_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($create_seasonal_rule_group_request));
            } else {
                $httpBody = $create_seasonal_rule_group_request;
            }
        } elseif (count($formParams) > 0) {
            if ($multipart) {
                $multipartContents = [];
                foreach ($formParams as $formParamName => $formParamValue) {
                    $formParamValueItems = is_array($formParamValue) ? $formParamValue : [$formParamValue];
                    foreach ($formParamValueItems as $formParamValueItem) {
                        $multipartContents[] = [
                            'name' => $formParamName,
                            'contents' => $formParamValueItem
                        ];
                    }
                }
                // for HTTP post (form)
                $httpBody = new MultipartStream($multipartContents);

            } elseif (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the form parameters
                $httpBody = \GuzzleHttp\Utils::jsonEncode($formParams);
            } else {
                // for HTTP post (form)
                $httpBody = ObjectSerializer::buildQuery($formParams);
            }
        }

        // this endpoint requires Bearer (API Key) authentication (access token)
        if (!empty($this->config->getAccessToken())) {
            $headers['Authorization'] = 'Bearer ' . $this->config->getAccessToken();
        }

        $defaultHeaders = [];
        if ($this->config->getUserAgent()) {
            $defaultHeaders['User-Agent'] = $this->config->getUserAgent();
        }

        $headers = array_merge(
            $defaultHeaders,
            $headerParams,
            $headers
        );

        $operationHost = $this->config->getHost();
        $query = ObjectSerializer::buildQuery($queryParams);
        return new Request(
            'PUT',
            $operationHost . $resourcePath . ($query ? "?{$query}" : ''),
            $headers,
            $httpBody
        );
    }

    /**
     * Operation setLengthOfStayDiscounts
     *
     * Set length-of-stay discounts
     *
     * @param  int $id Listing ID (required)
     * @param  \Repull\Model\SetLengthOfStayDiscountsRequest $set_length_of_stay_discounts_request set_length_of_stay_discounts_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['setLengthOfStayDiscounts'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\SetLengthOfStayDiscounts200Response|\Repull\Model\Error
     */
    public function setLengthOfStayDiscounts(
        int $id,
        \Repull\Model\SetLengthOfStayDiscountsRequest $set_length_of_stay_discounts_request,
        string $contentType = self::contentTypes['setLengthOfStayDiscounts'][0]
    ): \Repull\Model\SetLengthOfStayDiscounts200Response|\Repull\Model\Error
    {
        list($response) = $this->setLengthOfStayDiscountsWithHttpInfo($id, $set_length_of_stay_discounts_request, $contentType);
        return $response;
    }

    /**
     * Operation setLengthOfStayDiscountsWithHttpInfo
     *
     * Set length-of-stay discounts
     *
     * @param  int $id Listing ID (required)
     * @param  \Repull\Model\SetLengthOfStayDiscountsRequest $set_length_of_stay_discounts_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['setLengthOfStayDiscounts'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\SetLengthOfStayDiscounts200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function setLengthOfStayDiscountsWithHttpInfo(
        int $id,
        \Repull\Model\SetLengthOfStayDiscountsRequest $set_length_of_stay_discounts_request,
        string $contentType = self::contentTypes['setLengthOfStayDiscounts'][0]
    ): array
    {
        $request = $this->setLengthOfStayDiscountsRequest($id, $set_length_of_stay_discounts_request, $contentType);

        try {
            $options = $this->createHttpClientOption();
            try {
                $response = $this->client->send($request, $options);
            } catch (RequestException $e) {
                throw new ApiException(
                    "[{$e->getCode()}] {$e->getMessage()}",
                    (int) $e->getCode(),
                    $e->getResponse() ? $e->getResponse()->getHeaders() : null,
                    $e->getResponse() ? (string) $e->getResponse()->getBody() : null
                );
            } catch (ConnectException $e) {
                throw new ApiException(
                    "[{$e->getCode()}] {$e->getMessage()}",
                    (int) $e->getCode(),
                    null,
                    null
                );
            }

            $statusCode = $response->getStatusCode();

            switch($statusCode) {
                case 200:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\SetLengthOfStayDiscounts200Response',
                        $request,
                        $response,
                    );
                case 403:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 404:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 422:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
            }
            

            if ($statusCode < 200 || $statusCode > 299) {
                throw new ApiException(
                    sprintf(
                        '[%d] Error connecting to the API (%s)',
                        $statusCode,
                        (string) $request->getUri()
                    ),
                    $statusCode,
                    $response->getHeaders(),
                    (string) $response->getBody()
                );
            }

            return $this->handleResponseWithDataType(
                '\Repull\Model\SetLengthOfStayDiscounts200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\SetLengthOfStayDiscounts200Response',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 403:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 404:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 422:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation setLengthOfStayDiscountsAsync
     *
     * Set length-of-stay discounts
     *
     * @param  int $id Listing ID (required)
     * @param  \Repull\Model\SetLengthOfStayDiscountsRequest $set_length_of_stay_discounts_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['setLengthOfStayDiscounts'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function setLengthOfStayDiscountsAsync(
        int $id,
        \Repull\Model\SetLengthOfStayDiscountsRequest $set_length_of_stay_discounts_request,
        string $contentType = self::contentTypes['setLengthOfStayDiscounts'][0]
    ): PromiseInterface
    {
        return $this->setLengthOfStayDiscountsAsyncWithHttpInfo($id, $set_length_of_stay_discounts_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation setLengthOfStayDiscountsAsyncWithHttpInfo
     *
     * Set length-of-stay discounts
     *
     * @param  int $id Listing ID (required)
     * @param  \Repull\Model\SetLengthOfStayDiscountsRequest $set_length_of_stay_discounts_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['setLengthOfStayDiscounts'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function setLengthOfStayDiscountsAsyncWithHttpInfo(
        int $id,
        \Repull\Model\SetLengthOfStayDiscountsRequest $set_length_of_stay_discounts_request,
        string $contentType = self::contentTypes['setLengthOfStayDiscounts'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\SetLengthOfStayDiscounts200Response';
        $request = $this->setLengthOfStayDiscountsRequest($id, $set_length_of_stay_discounts_request, $contentType);

        return $this->client
            ->sendAsync($request, $this->createHttpClientOption())
            ->then(
                function ($response) use ($returnType) {
                    if (in_array($returnType, ['\SplFileObject', '\Psr\Http\Message\StreamInterface'])) {
                        $content = $response->getBody(); //stream goes to serializer
                    } else {
                        $content = (string) $response->getBody();
                        if ($returnType !== 'string') {
                            $content = json_decode($content);
                        }
                    }

                    return [
                        ObjectSerializer::deserialize($content, $returnType, []),
                        $response->getStatusCode(),
                        $response->getHeaders()
                    ];
                },
                function ($exception) {
                    $response = $exception->getResponse();
                    $statusCode = $response->getStatusCode();
                    throw new ApiException(
                        sprintf(
                            '[%d] Error connecting to the API (%s)',
                            $statusCode,
                            $exception->getRequest()->getUri()
                        ),
                        $statusCode,
                        $response->getHeaders(),
                        (string) $response->getBody()
                    );
                }
            );
    }

    /**
     * Create request for operation 'setLengthOfStayDiscounts'
     *
     * @param  int $id Listing ID (required)
     * @param  \Repull\Model\SetLengthOfStayDiscountsRequest $set_length_of_stay_discounts_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['setLengthOfStayDiscounts'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function setLengthOfStayDiscountsRequest(
        int $id,
        \Repull\Model\SetLengthOfStayDiscountsRequest $set_length_of_stay_discounts_request,
        string $contentType = self::contentTypes['setLengthOfStayDiscounts'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling setLengthOfStayDiscounts'
            );
        }

        // verify the required parameter 'set_length_of_stay_discounts_request' is set
        if ($set_length_of_stay_discounts_request === null || (is_array($set_length_of_stay_discounts_request) && count($set_length_of_stay_discounts_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $set_length_of_stay_discounts_request when calling setLengthOfStayDiscounts'
            );
        }


        $resourcePath = '/v1/listings/{id}/pricing/length-of-stay';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;



        // path params
        if ($id !== null) {
            $resourcePath = str_replace(
                '{id}',
                ObjectSerializer::toPathValue($id),
                $resourcePath
            );
        }


        $headers = $this->headerSelector->selectHeaders(
            ['application/json', ],
            $contentType,
            $multipart
        );

        // for model (json/xml)
        if (isset($set_length_of_stay_discounts_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($set_length_of_stay_discounts_request));
            } else {
                $httpBody = $set_length_of_stay_discounts_request;
            }
        } elseif (count($formParams) > 0) {
            if ($multipart) {
                $multipartContents = [];
                foreach ($formParams as $formParamName => $formParamValue) {
                    $formParamValueItems = is_array($formParamValue) ? $formParamValue : [$formParamValue];
                    foreach ($formParamValueItems as $formParamValueItem) {
                        $multipartContents[] = [
                            'name' => $formParamName,
                            'contents' => $formParamValueItem
                        ];
                    }
                }
                // for HTTP post (form)
                $httpBody = new MultipartStream($multipartContents);

            } elseif (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the form parameters
                $httpBody = \GuzzleHttp\Utils::jsonEncode($formParams);
            } else {
                // for HTTP post (form)
                $httpBody = ObjectSerializer::buildQuery($formParams);
            }
        }

        // this endpoint requires Bearer (API Key) authentication (access token)
        if (!empty($this->config->getAccessToken())) {
            $headers['Authorization'] = 'Bearer ' . $this->config->getAccessToken();
        }

        $defaultHeaders = [];
        if ($this->config->getUserAgent()) {
            $defaultHeaders['User-Agent'] = $this->config->getUserAgent();
        }

        $headers = array_merge(
            $defaultHeaders,
            $headerParams,
            $headers
        );

        $operationHost = $this->config->getHost();
        $query = ObjectSerializer::buildQuery($queryParams);
        return new Request(
            'PUT',
            $operationHost . $resourcePath . ($query ? "?{$query}" : ''),
            $headers,
            $httpBody
        );
    }

    /**
     * Operation setLengthOfStayPrices
     *
     * Set length-of-stay prices (beta)
     *
     * @param  int $id Listing ID (required)
     * @param  \Repull\Model\SetLengthOfStayPricesRequest $set_length_of_stay_prices_request set_length_of_stay_prices_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['setLengthOfStayPrices'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\SetLengthOfStayPrices200Response|\Repull\Model\Error
     */
    public function setLengthOfStayPrices(
        int $id,
        \Repull\Model\SetLengthOfStayPricesRequest $set_length_of_stay_prices_request,
        string $contentType = self::contentTypes['setLengthOfStayPrices'][0]
    ): \Repull\Model\SetLengthOfStayPrices200Response|\Repull\Model\Error
    {
        list($response) = $this->setLengthOfStayPricesWithHttpInfo($id, $set_length_of_stay_prices_request, $contentType);
        return $response;
    }

    /**
     * Operation setLengthOfStayPricesWithHttpInfo
     *
     * Set length-of-stay prices (beta)
     *
     * @param  int $id Listing ID (required)
     * @param  \Repull\Model\SetLengthOfStayPricesRequest $set_length_of_stay_prices_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['setLengthOfStayPrices'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\SetLengthOfStayPrices200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function setLengthOfStayPricesWithHttpInfo(
        int $id,
        \Repull\Model\SetLengthOfStayPricesRequest $set_length_of_stay_prices_request,
        string $contentType = self::contentTypes['setLengthOfStayPrices'][0]
    ): array
    {
        $request = $this->setLengthOfStayPricesRequest($id, $set_length_of_stay_prices_request, $contentType);

        try {
            $options = $this->createHttpClientOption();
            try {
                $response = $this->client->send($request, $options);
            } catch (RequestException $e) {
                throw new ApiException(
                    "[{$e->getCode()}] {$e->getMessage()}",
                    (int) $e->getCode(),
                    $e->getResponse() ? $e->getResponse()->getHeaders() : null,
                    $e->getResponse() ? (string) $e->getResponse()->getBody() : null
                );
            } catch (ConnectException $e) {
                throw new ApiException(
                    "[{$e->getCode()}] {$e->getMessage()}",
                    (int) $e->getCode(),
                    null,
                    null
                );
            }

            $statusCode = $response->getStatusCode();

            switch($statusCode) {
                case 200:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\SetLengthOfStayPrices200Response',
                        $request,
                        $response,
                    );
                case 403:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 404:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 409:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 422:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
            }
            

            if ($statusCode < 200 || $statusCode > 299) {
                throw new ApiException(
                    sprintf(
                        '[%d] Error connecting to the API (%s)',
                        $statusCode,
                        (string) $request->getUri()
                    ),
                    $statusCode,
                    $response->getHeaders(),
                    (string) $response->getBody()
                );
            }

            return $this->handleResponseWithDataType(
                '\Repull\Model\SetLengthOfStayPrices200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\SetLengthOfStayPrices200Response',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 403:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 404:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 409:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 422:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation setLengthOfStayPricesAsync
     *
     * Set length-of-stay prices (beta)
     *
     * @param  int $id Listing ID (required)
     * @param  \Repull\Model\SetLengthOfStayPricesRequest $set_length_of_stay_prices_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['setLengthOfStayPrices'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function setLengthOfStayPricesAsync(
        int $id,
        \Repull\Model\SetLengthOfStayPricesRequest $set_length_of_stay_prices_request,
        string $contentType = self::contentTypes['setLengthOfStayPrices'][0]
    ): PromiseInterface
    {
        return $this->setLengthOfStayPricesAsyncWithHttpInfo($id, $set_length_of_stay_prices_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation setLengthOfStayPricesAsyncWithHttpInfo
     *
     * Set length-of-stay prices (beta)
     *
     * @param  int $id Listing ID (required)
     * @param  \Repull\Model\SetLengthOfStayPricesRequest $set_length_of_stay_prices_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['setLengthOfStayPrices'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function setLengthOfStayPricesAsyncWithHttpInfo(
        int $id,
        \Repull\Model\SetLengthOfStayPricesRequest $set_length_of_stay_prices_request,
        string $contentType = self::contentTypes['setLengthOfStayPrices'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\SetLengthOfStayPrices200Response';
        $request = $this->setLengthOfStayPricesRequest($id, $set_length_of_stay_prices_request, $contentType);

        return $this->client
            ->sendAsync($request, $this->createHttpClientOption())
            ->then(
                function ($response) use ($returnType) {
                    if (in_array($returnType, ['\SplFileObject', '\Psr\Http\Message\StreamInterface'])) {
                        $content = $response->getBody(); //stream goes to serializer
                    } else {
                        $content = (string) $response->getBody();
                        if ($returnType !== 'string') {
                            $content = json_decode($content);
                        }
                    }

                    return [
                        ObjectSerializer::deserialize($content, $returnType, []),
                        $response->getStatusCode(),
                        $response->getHeaders()
                    ];
                },
                function ($exception) {
                    $response = $exception->getResponse();
                    $statusCode = $response->getStatusCode();
                    throw new ApiException(
                        sprintf(
                            '[%d] Error connecting to the API (%s)',
                            $statusCode,
                            $exception->getRequest()->getUri()
                        ),
                        $statusCode,
                        $response->getHeaders(),
                        (string) $response->getBody()
                    );
                }
            );
    }

    /**
     * Create request for operation 'setLengthOfStayPrices'
     *
     * @param  int $id Listing ID (required)
     * @param  \Repull\Model\SetLengthOfStayPricesRequest $set_length_of_stay_prices_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['setLengthOfStayPrices'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function setLengthOfStayPricesRequest(
        int $id,
        \Repull\Model\SetLengthOfStayPricesRequest $set_length_of_stay_prices_request,
        string $contentType = self::contentTypes['setLengthOfStayPrices'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling setLengthOfStayPrices'
            );
        }

        // verify the required parameter 'set_length_of_stay_prices_request' is set
        if ($set_length_of_stay_prices_request === null || (is_array($set_length_of_stay_prices_request) && count($set_length_of_stay_prices_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $set_length_of_stay_prices_request when calling setLengthOfStayPrices'
            );
        }


        $resourcePath = '/v1/listings/{id}/pricing/length-of-stay/prices';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;



        // path params
        if ($id !== null) {
            $resourcePath = str_replace(
                '{id}',
                ObjectSerializer::toPathValue($id),
                $resourcePath
            );
        }


        $headers = $this->headerSelector->selectHeaders(
            ['application/json', ],
            $contentType,
            $multipart
        );

        // for model (json/xml)
        if (isset($set_length_of_stay_prices_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($set_length_of_stay_prices_request));
            } else {
                $httpBody = $set_length_of_stay_prices_request;
            }
        } elseif (count($formParams) > 0) {
            if ($multipart) {
                $multipartContents = [];
                foreach ($formParams as $formParamName => $formParamValue) {
                    $formParamValueItems = is_array($formParamValue) ? $formParamValue : [$formParamValue];
                    foreach ($formParamValueItems as $formParamValueItem) {
                        $multipartContents[] = [
                            'name' => $formParamName,
                            'contents' => $formParamValueItem
                        ];
                    }
                }
                // for HTTP post (form)
                $httpBody = new MultipartStream($multipartContents);

            } elseif (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the form parameters
                $httpBody = \GuzzleHttp\Utils::jsonEncode($formParams);
            } else {
                // for HTTP post (form)
                $httpBody = ObjectSerializer::buildQuery($formParams);
            }
        }

        // this endpoint requires Bearer (API Key) authentication (access token)
        if (!empty($this->config->getAccessToken())) {
            $headers['Authorization'] = 'Bearer ' . $this->config->getAccessToken();
        }

        $defaultHeaders = [];
        if ($this->config->getUserAgent()) {
            $defaultHeaders['User-Agent'] = $this->config->getUserAgent();
        }

        $headers = array_merge(
            $defaultHeaders,
            $headerParams,
            $headers
        );

        $operationHost = $this->config->getHost();
        $query = ObjectSerializer::buildQuery($queryParams);
        return new Request(
            'PUT',
            $operationHost . $resourcePath . ($query ? "?{$query}" : ''),
            $headers,
            $httpBody
        );
    }

    /**
     * Operation updateListingPricing
     *
     * Apply or remove seasonal rule groups on a listing
     *
     * @param  int $id Listing ID (required)
     * @param  \Repull\Model\UpdateListingPricingRequest $update_listing_pricing_request update_listing_pricing_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateListingPricing'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\GetListingPricing200ResponseOneOf|\Repull\Model\Error
     */
    public function updateListingPricing(
        int $id,
        \Repull\Model\UpdateListingPricingRequest $update_listing_pricing_request,
        string $contentType = self::contentTypes['updateListingPricing'][0]
    ): \Repull\Model\GetListingPricing200ResponseOneOf|\Repull\Model\Error
    {
        list($response) = $this->updateListingPricingWithHttpInfo($id, $update_listing_pricing_request, $contentType);
        return $response;
    }

    /**
     * Operation updateListingPricingWithHttpInfo
     *
     * Apply or remove seasonal rule groups on a listing
     *
     * @param  int $id Listing ID (required)
     * @param  \Repull\Model\UpdateListingPricingRequest $update_listing_pricing_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateListingPricing'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\GetListingPricing200ResponseOneOf|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function updateListingPricingWithHttpInfo(
        int $id,
        \Repull\Model\UpdateListingPricingRequest $update_listing_pricing_request,
        string $contentType = self::contentTypes['updateListingPricing'][0]
    ): array
    {
        $request = $this->updateListingPricingRequest($id, $update_listing_pricing_request, $contentType);

        try {
            $options = $this->createHttpClientOption();
            try {
                $response = $this->client->send($request, $options);
            } catch (RequestException $e) {
                throw new ApiException(
                    "[{$e->getCode()}] {$e->getMessage()}",
                    (int) $e->getCode(),
                    $e->getResponse() ? $e->getResponse()->getHeaders() : null,
                    $e->getResponse() ? (string) $e->getResponse()->getBody() : null
                );
            } catch (ConnectException $e) {
                throw new ApiException(
                    "[{$e->getCode()}] {$e->getMessage()}",
                    (int) $e->getCode(),
                    null,
                    null
                );
            }

            $statusCode = $response->getStatusCode();

            switch($statusCode) {
                case 200:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\GetListingPricing200ResponseOneOf',
                        $request,
                        $response,
                    );
                case 401:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 403:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 404:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 422:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 429:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 502:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
            }
            

            if ($statusCode < 200 || $statusCode > 299) {
                throw new ApiException(
                    sprintf(
                        '[%d] Error connecting to the API (%s)',
                        $statusCode,
                        (string) $request->getUri()
                    ),
                    $statusCode,
                    $response->getHeaders(),
                    (string) $response->getBody()
                );
            }

            return $this->handleResponseWithDataType(
                '\Repull\Model\GetListingPricing200ResponseOneOf',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\GetListingPricing200ResponseOneOf',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 401:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 403:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 404:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 422:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 429:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 502:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation updateListingPricingAsync
     *
     * Apply or remove seasonal rule groups on a listing
     *
     * @param  int $id Listing ID (required)
     * @param  \Repull\Model\UpdateListingPricingRequest $update_listing_pricing_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateListingPricing'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function updateListingPricingAsync(
        int $id,
        \Repull\Model\UpdateListingPricingRequest $update_listing_pricing_request,
        string $contentType = self::contentTypes['updateListingPricing'][0]
    ): PromiseInterface
    {
        return $this->updateListingPricingAsyncWithHttpInfo($id, $update_listing_pricing_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation updateListingPricingAsyncWithHttpInfo
     *
     * Apply or remove seasonal rule groups on a listing
     *
     * @param  int $id Listing ID (required)
     * @param  \Repull\Model\UpdateListingPricingRequest $update_listing_pricing_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateListingPricing'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function updateListingPricingAsyncWithHttpInfo(
        int $id,
        \Repull\Model\UpdateListingPricingRequest $update_listing_pricing_request,
        string $contentType = self::contentTypes['updateListingPricing'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\GetListingPricing200ResponseOneOf';
        $request = $this->updateListingPricingRequest($id, $update_listing_pricing_request, $contentType);

        return $this->client
            ->sendAsync($request, $this->createHttpClientOption())
            ->then(
                function ($response) use ($returnType) {
                    if (in_array($returnType, ['\SplFileObject', '\Psr\Http\Message\StreamInterface'])) {
                        $content = $response->getBody(); //stream goes to serializer
                    } else {
                        $content = (string) $response->getBody();
                        if ($returnType !== 'string') {
                            $content = json_decode($content);
                        }
                    }

                    return [
                        ObjectSerializer::deserialize($content, $returnType, []),
                        $response->getStatusCode(),
                        $response->getHeaders()
                    ];
                },
                function ($exception) {
                    $response = $exception->getResponse();
                    $statusCode = $response->getStatusCode();
                    throw new ApiException(
                        sprintf(
                            '[%d] Error connecting to the API (%s)',
                            $statusCode,
                            $exception->getRequest()->getUri()
                        ),
                        $statusCode,
                        $response->getHeaders(),
                        (string) $response->getBody()
                    );
                }
            );
    }

    /**
     * Create request for operation 'updateListingPricing'
     *
     * @param  int $id Listing ID (required)
     * @param  \Repull\Model\UpdateListingPricingRequest $update_listing_pricing_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateListingPricing'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function updateListingPricingRequest(
        int $id,
        \Repull\Model\UpdateListingPricingRequest $update_listing_pricing_request,
        string $contentType = self::contentTypes['updateListingPricing'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling updateListingPricing'
            );
        }

        // verify the required parameter 'update_listing_pricing_request' is set
        if ($update_listing_pricing_request === null || (is_array($update_listing_pricing_request) && count($update_listing_pricing_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $update_listing_pricing_request when calling updateListingPricing'
            );
        }


        $resourcePath = '/v1/listings/{id}/pricing';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;



        // path params
        if ($id !== null) {
            $resourcePath = str_replace(
                '{id}',
                ObjectSerializer::toPathValue($id),
                $resourcePath
            );
        }


        $headers = $this->headerSelector->selectHeaders(
            ['application/json', ],
            $contentType,
            $multipart
        );

        // for model (json/xml)
        if (isset($update_listing_pricing_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($update_listing_pricing_request));
            } else {
                $httpBody = $update_listing_pricing_request;
            }
        } elseif (count($formParams) > 0) {
            if ($multipart) {
                $multipartContents = [];
                foreach ($formParams as $formParamName => $formParamValue) {
                    $formParamValueItems = is_array($formParamValue) ? $formParamValue : [$formParamValue];
                    foreach ($formParamValueItems as $formParamValueItem) {
                        $multipartContents[] = [
                            'name' => $formParamName,
                            'contents' => $formParamValueItem
                        ];
                    }
                }
                // for HTTP post (form)
                $httpBody = new MultipartStream($multipartContents);

            } elseif (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the form parameters
                $httpBody = \GuzzleHttp\Utils::jsonEncode($formParams);
            } else {
                // for HTTP post (form)
                $httpBody = ObjectSerializer::buildQuery($formParams);
            }
        }

        // this endpoint requires Bearer (API Key) authentication (access token)
        if (!empty($this->config->getAccessToken())) {
            $headers['Authorization'] = 'Bearer ' . $this->config->getAccessToken();
        }

        $defaultHeaders = [];
        if ($this->config->getUserAgent()) {
            $defaultHeaders['User-Agent'] = $this->config->getUserAgent();
        }

        $headers = array_merge(
            $defaultHeaders,
            $headerParams,
            $headers
        );

        $operationHost = $this->config->getHost();
        $query = ObjectSerializer::buildQuery($queryParams);
        return new Request(
            'PUT',
            $operationHost . $resourcePath . ($query ? "?{$query}" : ''),
            $headers,
            $httpBody
        );
    }

    /**
     * Operation updateListingPricingStrategy
     *
     * Update pricing strategy
     *
     * @param  int $id id (required)
     * @param  \Repull\Model\ListingPricingStrategyInput $listing_pricing_strategy_input listing_pricing_strategy_input (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateListingPricingStrategy'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\UpdateListingPricingStrategy200Response|\Repull\Model\Error
     */
    public function updateListingPricingStrategy(
        int $id,
        \Repull\Model\ListingPricingStrategyInput $listing_pricing_strategy_input,
        string $contentType = self::contentTypes['updateListingPricingStrategy'][0]
    ): \Repull\Model\UpdateListingPricingStrategy200Response|\Repull\Model\Error
    {
        list($response) = $this->updateListingPricingStrategyWithHttpInfo($id, $listing_pricing_strategy_input, $contentType);
        return $response;
    }

    /**
     * Operation updateListingPricingStrategyWithHttpInfo
     *
     * Update pricing strategy
     *
     * @param  int $id (required)
     * @param  \Repull\Model\ListingPricingStrategyInput $listing_pricing_strategy_input (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateListingPricingStrategy'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\UpdateListingPricingStrategy200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function updateListingPricingStrategyWithHttpInfo(
        int $id,
        \Repull\Model\ListingPricingStrategyInput $listing_pricing_strategy_input,
        string $contentType = self::contentTypes['updateListingPricingStrategy'][0]
    ): array
    {
        $request = $this->updateListingPricingStrategyRequest($id, $listing_pricing_strategy_input, $contentType);

        try {
            $options = $this->createHttpClientOption();
            try {
                $response = $this->client->send($request, $options);
            } catch (RequestException $e) {
                throw new ApiException(
                    "[{$e->getCode()}] {$e->getMessage()}",
                    (int) $e->getCode(),
                    $e->getResponse() ? $e->getResponse()->getHeaders() : null,
                    $e->getResponse() ? (string) $e->getResponse()->getBody() : null
                );
            } catch (ConnectException $e) {
                throw new ApiException(
                    "[{$e->getCode()}] {$e->getMessage()}",
                    (int) $e->getCode(),
                    null,
                    null
                );
            }

            $statusCode = $response->getStatusCode();

            switch($statusCode) {
                case 200:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\UpdateListingPricingStrategy200Response',
                        $request,
                        $response,
                    );
                case 401:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 403:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 404:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 422:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
            }
            

            if ($statusCode < 200 || $statusCode > 299) {
                throw new ApiException(
                    sprintf(
                        '[%d] Error connecting to the API (%s)',
                        $statusCode,
                        (string) $request->getUri()
                    ),
                    $statusCode,
                    $response->getHeaders(),
                    (string) $response->getBody()
                );
            }

            return $this->handleResponseWithDataType(
                '\Repull\Model\UpdateListingPricingStrategy200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\UpdateListingPricingStrategy200Response',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 401:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 403:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 404:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 422:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation updateListingPricingStrategyAsync
     *
     * Update pricing strategy
     *
     * @param  int $id (required)
     * @param  \Repull\Model\ListingPricingStrategyInput $listing_pricing_strategy_input (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateListingPricingStrategy'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function updateListingPricingStrategyAsync(
        int $id,
        \Repull\Model\ListingPricingStrategyInput $listing_pricing_strategy_input,
        string $contentType = self::contentTypes['updateListingPricingStrategy'][0]
    ): PromiseInterface
    {
        return $this->updateListingPricingStrategyAsyncWithHttpInfo($id, $listing_pricing_strategy_input, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation updateListingPricingStrategyAsyncWithHttpInfo
     *
     * Update pricing strategy
     *
     * @param  int $id (required)
     * @param  \Repull\Model\ListingPricingStrategyInput $listing_pricing_strategy_input (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateListingPricingStrategy'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function updateListingPricingStrategyAsyncWithHttpInfo(
        int $id,
        \Repull\Model\ListingPricingStrategyInput $listing_pricing_strategy_input,
        string $contentType = self::contentTypes['updateListingPricingStrategy'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\UpdateListingPricingStrategy200Response';
        $request = $this->updateListingPricingStrategyRequest($id, $listing_pricing_strategy_input, $contentType);

        return $this->client
            ->sendAsync($request, $this->createHttpClientOption())
            ->then(
                function ($response) use ($returnType) {
                    if (in_array($returnType, ['\SplFileObject', '\Psr\Http\Message\StreamInterface'])) {
                        $content = $response->getBody(); //stream goes to serializer
                    } else {
                        $content = (string) $response->getBody();
                        if ($returnType !== 'string') {
                            $content = json_decode($content);
                        }
                    }

                    return [
                        ObjectSerializer::deserialize($content, $returnType, []),
                        $response->getStatusCode(),
                        $response->getHeaders()
                    ];
                },
                function ($exception) {
                    $response = $exception->getResponse();
                    $statusCode = $response->getStatusCode();
                    throw new ApiException(
                        sprintf(
                            '[%d] Error connecting to the API (%s)',
                            $statusCode,
                            $exception->getRequest()->getUri()
                        ),
                        $statusCode,
                        $response->getHeaders(),
                        (string) $response->getBody()
                    );
                }
            );
    }

    /**
     * Create request for operation 'updateListingPricingStrategy'
     *
     * @param  int $id (required)
     * @param  \Repull\Model\ListingPricingStrategyInput $listing_pricing_strategy_input (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateListingPricingStrategy'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function updateListingPricingStrategyRequest(
        int $id,
        \Repull\Model\ListingPricingStrategyInput $listing_pricing_strategy_input,
        string $contentType = self::contentTypes['updateListingPricingStrategy'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling updateListingPricingStrategy'
            );
        }

        // verify the required parameter 'listing_pricing_strategy_input' is set
        if ($listing_pricing_strategy_input === null || (is_array($listing_pricing_strategy_input) && count($listing_pricing_strategy_input) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $listing_pricing_strategy_input when calling updateListingPricingStrategy'
            );
        }


        $resourcePath = '/v1/listings/{id}/pricing/strategy';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;



        // path params
        if ($id !== null) {
            $resourcePath = str_replace(
                '{id}',
                ObjectSerializer::toPathValue($id),
                $resourcePath
            );
        }


        $headers = $this->headerSelector->selectHeaders(
            ['application/json', ],
            $contentType,
            $multipart
        );

        // for model (json/xml)
        if (isset($listing_pricing_strategy_input)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($listing_pricing_strategy_input));
            } else {
                $httpBody = $listing_pricing_strategy_input;
            }
        } elseif (count($formParams) > 0) {
            if ($multipart) {
                $multipartContents = [];
                foreach ($formParams as $formParamName => $formParamValue) {
                    $formParamValueItems = is_array($formParamValue) ? $formParamValue : [$formParamValue];
                    foreach ($formParamValueItems as $formParamValueItem) {
                        $multipartContents[] = [
                            'name' => $formParamName,
                            'contents' => $formParamValueItem
                        ];
                    }
                }
                // for HTTP post (form)
                $httpBody = new MultipartStream($multipartContents);

            } elseif (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the form parameters
                $httpBody = \GuzzleHttp\Utils::jsonEncode($formParams);
            } else {
                // for HTTP post (form)
                $httpBody = ObjectSerializer::buildQuery($formParams);
            }
        }

        // this endpoint requires Bearer (API Key) authentication (access token)
        if (!empty($this->config->getAccessToken())) {
            $headers['Authorization'] = 'Bearer ' . $this->config->getAccessToken();
        }

        $defaultHeaders = [];
        if ($this->config->getUserAgent()) {
            $defaultHeaders['User-Agent'] = $this->config->getUserAgent();
        }

        $headers = array_merge(
            $defaultHeaders,
            $headerParams,
            $headers
        );

        $operationHost = $this->config->getHost();
        $query = ObjectSerializer::buildQuery($queryParams);
        return new Request(
            'PUT',
            $operationHost . $resourcePath . ($query ? "?{$query}" : ''),
            $headers,
            $httpBody
        );
    }

    /**
     * Create http client option
     *
     * @throws \RuntimeException on file opening failure
     * @return array of http client options
     */
    protected function createHttpClientOption(): array
    {
        $options = [];
        if ($this->config->getDebug()) {
            $options[RequestOptions::DEBUG] = fopen($this->config->getDebugFile(), 'a');
            if (!$options[RequestOptions::DEBUG]) {
                throw new \RuntimeException('Failed to open the debug file: ' . $this->config->getDebugFile());
            }
        }

        return $options;
    }

    private function handleResponseWithDataType(
        string $dataType,
        RequestInterface $request,
        ResponseInterface $response,
    ): array {
        if (in_array($dataType, ['\SplFileObject', '\Psr\Http\Message\StreamInterface'])) {
            $content = $response->getBody(); //stream goes to serializer
        } else {
            $content = (string) $response->getBody();
            if ($dataType !== 'string') {
                try {
                    $content = json_decode($content, false, 512, JSON_THROW_ON_ERROR);
                } catch (\JsonException $exception) {
                    throw new ApiException(
                        sprintf(
                            'Error JSON decoding server response (%s)',
                            $request->getUri()
                        ),
                        $response->getStatusCode(),
                        $response->getHeaders(),
                        $content
                    );
                }
            }
        }

        return [
            ObjectSerializer::deserialize($content, $dataType, []),
            $response->getStatusCode(),
            $response->getHeaders()
        ];
    }

    private function responseWithinRangeCode(
        string $rangeCode,
        int $statusCode,
    ): bool {
        $left = (int) ($rangeCode[0].'00');
        $right = (int) ($rangeCode[0].'99');

        return $statusCode >= $left && $statusCode <= $right;
    }
}
