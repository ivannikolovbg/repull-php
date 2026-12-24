<?php
/**
 * AvailabilityApi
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
 * AvailabilityApi Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 */
class AvailabilityApi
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
        'batchUpdateAvailability' => [
            'application/json',
        ],
        'getAvailability' => [
            'application/json',
        ],
        'getAvailabilityJob' => [
            'application/json',
        ],
        'getListingBaseRates' => [
            'application/json',
        ],
        'listAvailability' => [
            'application/json',
        ],
        'updateAvailability' => [
            'application/json',
        ],
        'updateListingBaseRates' => [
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
     * Operation batchUpdateAvailability
     *
     * Update availability across many properties
     *
     * @param  \Repull\Model\BatchUpdateAvailabilityRequest $batch_update_availability_request batch_update_availability_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['batchUpdateAvailability'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\BatchUpdateAvailability200Response|\Repull\Model\Error
     */
    public function batchUpdateAvailability(
        \Repull\Model\BatchUpdateAvailabilityRequest $batch_update_availability_request,
        string $contentType = self::contentTypes['batchUpdateAvailability'][0]
    ): \Repull\Model\BatchUpdateAvailability200Response|\Repull\Model\Error
    {
        list($response) = $this->batchUpdateAvailabilityWithHttpInfo($batch_update_availability_request, $contentType);
        return $response;
    }

    /**
     * Operation batchUpdateAvailabilityWithHttpInfo
     *
     * Update availability across many properties
     *
     * @param  \Repull\Model\BatchUpdateAvailabilityRequest $batch_update_availability_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['batchUpdateAvailability'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\BatchUpdateAvailability200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function batchUpdateAvailabilityWithHttpInfo(
        \Repull\Model\BatchUpdateAvailabilityRequest $batch_update_availability_request,
        string $contentType = self::contentTypes['batchUpdateAvailability'][0]
    ): array
    {
        $request = $this->batchUpdateAvailabilityRequest($batch_update_availability_request, $contentType);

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
                        '\Repull\Model\BatchUpdateAvailability200Response',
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
                '\Repull\Model\BatchUpdateAvailability200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\BatchUpdateAvailability200Response',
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
     * Operation batchUpdateAvailabilityAsync
     *
     * Update availability across many properties
     *
     * @param  \Repull\Model\BatchUpdateAvailabilityRequest $batch_update_availability_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['batchUpdateAvailability'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function batchUpdateAvailabilityAsync(
        \Repull\Model\BatchUpdateAvailabilityRequest $batch_update_availability_request,
        string $contentType = self::contentTypes['batchUpdateAvailability'][0]
    ): PromiseInterface
    {
        return $this->batchUpdateAvailabilityAsyncWithHttpInfo($batch_update_availability_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation batchUpdateAvailabilityAsyncWithHttpInfo
     *
     * Update availability across many properties
     *
     * @param  \Repull\Model\BatchUpdateAvailabilityRequest $batch_update_availability_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['batchUpdateAvailability'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function batchUpdateAvailabilityAsyncWithHttpInfo(
        \Repull\Model\BatchUpdateAvailabilityRequest $batch_update_availability_request,
        string $contentType = self::contentTypes['batchUpdateAvailability'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\BatchUpdateAvailability200Response';
        $request = $this->batchUpdateAvailabilityRequest($batch_update_availability_request, $contentType);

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
     * Create request for operation 'batchUpdateAvailability'
     *
     * @param  \Repull\Model\BatchUpdateAvailabilityRequest $batch_update_availability_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['batchUpdateAvailability'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function batchUpdateAvailabilityRequest(
        \Repull\Model\BatchUpdateAvailabilityRequest $batch_update_availability_request,
        string $contentType = self::contentTypes['batchUpdateAvailability'][0]
    ): Request
    {

        // verify the required parameter 'batch_update_availability_request' is set
        if ($batch_update_availability_request === null || (is_array($batch_update_availability_request) && count($batch_update_availability_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $batch_update_availability_request when calling batchUpdateAvailability'
            );
        }


        $resourcePath = '/v1/availability/batch';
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
        if (isset($batch_update_availability_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($batch_update_availability_request));
            } else {
                $httpBody = $batch_update_availability_request;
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
            'PATCH',
            $operationHost . $resourcePath . ($query ? "?{$query}" : ''),
            $headers,
            $httpBody
        );
    }

    /**
     * Operation getAvailability
     *
     * Get property availability
     *
     * @param  int $property_id Repull property id (equal to &#x60;listings.id&#x60;; the same integer used as &#x60;propertyId&#x60; on availability and &#x60;listingId&#x60; on reservations). (required)
     * @param  \DateTime $from Start of the window (inclusive), ISO &#x60;YYYY-MM-DD&#x60;. Required — missing/malformed returns 422. &#x60;startDate&#x60; and &#x60;start_date&#x60; are accepted as aliases. (required)
     * @param  \DateTime $to End of the window (inclusive), ISO &#x60;YYYY-MM-DD&#x60;. Required — missing/malformed returns 422. &#x60;endDate&#x60; and &#x60;end_date&#x60; are accepted as aliases, or give &#x60;number_of_days&#x60; instead. (required)
     * @param  int|null $number_of_days Window length in days counted from &#x60;from&#x60;, instead of &#x60;to&#x60; — the parameter &#x60;GET /v1/channels/booking/availability&#x60; takes. (optional)
     * @param  string|null $source &#x60;stored&#x60; (default): Repull&#39;s calendar. &#x60;channel&#x60;: Booking.com live, per rate plan. (optional, default to 'stored')
     * @param  bool|null $room_level With &#x60;source&#x3D;channel&#x60;: &#x60;false&#x60; asks Booking.com for its per-rate-plan read instead of the room-level one. (optional, default to true)
     * @param  string|null $include With &#x60;source&#x3D;channel&#x60;, &#x60;include&#x3D;channel_data&#x60; adds Booking.com&#39;s answer as it came, under &#x60;channelData&#x60;. (optional)
     * @param  string|null $channel With &#x60;source&#x3D;channel&#x60;: which channel to read, when the listing is on both Booking.com and Vrbo. (optional)
     * @param  string|null $vrbo_listing_number With &#x60;source&#x3D;channel&#x60; on Vrbo, and with &#x60;channels: [\&quot;vrbo\&quot;]&#x60; writes: the Vrbo listing number, when the listing is linked to more than one Vrbo unit. (optional)
     * @param  string|null $hotel_id With &#x60;source&#x3D;channel&#x60;: the Booking.com property, when the listing is published under several. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getAvailability'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\GetAvailability200Response|\Repull\Model\Error
     */
    public function getAvailability(
        int $property_id,
        \DateTime $from,
        \DateTime $to,
        ?int $number_of_days = null,
        ?string $source = 'stored',
        ?bool $room_level = true,
        ?string $include = null,
        ?string $channel = null,
        ?string $vrbo_listing_number = null,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getAvailability'][0]
    ): \Repull\Model\GetAvailability200Response|\Repull\Model\Error
    {
        list($response) = $this->getAvailabilityWithHttpInfo($property_id, $from, $to, $number_of_days, $source, $room_level, $include, $channel, $vrbo_listing_number, $hotel_id, $contentType);
        return $response;
    }

    /**
     * Operation getAvailabilityWithHttpInfo
     *
     * Get property availability
     *
     * @param  int $property_id Repull property id (equal to &#x60;listings.id&#x60;; the same integer used as &#x60;propertyId&#x60; on availability and &#x60;listingId&#x60; on reservations). (required)
     * @param  \DateTime $from Start of the window (inclusive), ISO &#x60;YYYY-MM-DD&#x60;. Required — missing/malformed returns 422. &#x60;startDate&#x60; and &#x60;start_date&#x60; are accepted as aliases. (required)
     * @param  \DateTime $to End of the window (inclusive), ISO &#x60;YYYY-MM-DD&#x60;. Required — missing/malformed returns 422. &#x60;endDate&#x60; and &#x60;end_date&#x60; are accepted as aliases, or give &#x60;number_of_days&#x60; instead. (required)
     * @param  int|null $number_of_days Window length in days counted from &#x60;from&#x60;, instead of &#x60;to&#x60; — the parameter &#x60;GET /v1/channels/booking/availability&#x60; takes. (optional)
     * @param  string|null $source &#x60;stored&#x60; (default): Repull&#39;s calendar. &#x60;channel&#x60;: Booking.com live, per rate plan. (optional, default to 'stored')
     * @param  bool|null $room_level With &#x60;source&#x3D;channel&#x60;: &#x60;false&#x60; asks Booking.com for its per-rate-plan read instead of the room-level one. (optional, default to true)
     * @param  string|null $include With &#x60;source&#x3D;channel&#x60;, &#x60;include&#x3D;channel_data&#x60; adds Booking.com&#39;s answer as it came, under &#x60;channelData&#x60;. (optional)
     * @param  string|null $channel With &#x60;source&#x3D;channel&#x60;: which channel to read, when the listing is on both Booking.com and Vrbo. (optional)
     * @param  string|null $vrbo_listing_number With &#x60;source&#x3D;channel&#x60; on Vrbo, and with &#x60;channels: [\&quot;vrbo\&quot;]&#x60; writes: the Vrbo listing number, when the listing is linked to more than one Vrbo unit. (optional)
     * @param  string|null $hotel_id With &#x60;source&#x3D;channel&#x60;: the Booking.com property, when the listing is published under several. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getAvailability'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\GetAvailability200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function getAvailabilityWithHttpInfo(
        int $property_id,
        \DateTime $from,
        \DateTime $to,
        ?int $number_of_days = null,
        ?string $source = 'stored',
        ?bool $room_level = true,
        ?string $include = null,
        ?string $channel = null,
        ?string $vrbo_listing_number = null,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getAvailability'][0]
    ): array
    {
        $request = $this->getAvailabilityRequest($property_id, $from, $to, $number_of_days, $source, $room_level, $include, $channel, $vrbo_listing_number, $hotel_id, $contentType);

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
                        '\Repull\Model\GetAvailability200Response',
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
                '\Repull\Model\GetAvailability200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\GetAvailability200Response',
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
     * Operation getAvailabilityAsync
     *
     * Get property availability
     *
     * @param  int $property_id Repull property id (equal to &#x60;listings.id&#x60;; the same integer used as &#x60;propertyId&#x60; on availability and &#x60;listingId&#x60; on reservations). (required)
     * @param  \DateTime $from Start of the window (inclusive), ISO &#x60;YYYY-MM-DD&#x60;. Required — missing/malformed returns 422. &#x60;startDate&#x60; and &#x60;start_date&#x60; are accepted as aliases. (required)
     * @param  \DateTime $to End of the window (inclusive), ISO &#x60;YYYY-MM-DD&#x60;. Required — missing/malformed returns 422. &#x60;endDate&#x60; and &#x60;end_date&#x60; are accepted as aliases, or give &#x60;number_of_days&#x60; instead. (required)
     * @param  int|null $number_of_days Window length in days counted from &#x60;from&#x60;, instead of &#x60;to&#x60; — the parameter &#x60;GET /v1/channels/booking/availability&#x60; takes. (optional)
     * @param  string|null $source &#x60;stored&#x60; (default): Repull&#39;s calendar. &#x60;channel&#x60;: Booking.com live, per rate plan. (optional, default to 'stored')
     * @param  bool|null $room_level With &#x60;source&#x3D;channel&#x60;: &#x60;false&#x60; asks Booking.com for its per-rate-plan read instead of the room-level one. (optional, default to true)
     * @param  string|null $include With &#x60;source&#x3D;channel&#x60;, &#x60;include&#x3D;channel_data&#x60; adds Booking.com&#39;s answer as it came, under &#x60;channelData&#x60;. (optional)
     * @param  string|null $channel With &#x60;source&#x3D;channel&#x60;: which channel to read, when the listing is on both Booking.com and Vrbo. (optional)
     * @param  string|null $vrbo_listing_number With &#x60;source&#x3D;channel&#x60; on Vrbo, and with &#x60;channels: [\&quot;vrbo\&quot;]&#x60; writes: the Vrbo listing number, when the listing is linked to more than one Vrbo unit. (optional)
     * @param  string|null $hotel_id With &#x60;source&#x3D;channel&#x60;: the Booking.com property, when the listing is published under several. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getAvailability'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getAvailabilityAsync(
        int $property_id,
        \DateTime $from,
        \DateTime $to,
        ?int $number_of_days = null,
        ?string $source = 'stored',
        ?bool $room_level = true,
        ?string $include = null,
        ?string $channel = null,
        ?string $vrbo_listing_number = null,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getAvailability'][0]
    ): PromiseInterface
    {
        return $this->getAvailabilityAsyncWithHttpInfo($property_id, $from, $to, $number_of_days, $source, $room_level, $include, $channel, $vrbo_listing_number, $hotel_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation getAvailabilityAsyncWithHttpInfo
     *
     * Get property availability
     *
     * @param  int $property_id Repull property id (equal to &#x60;listings.id&#x60;; the same integer used as &#x60;propertyId&#x60; on availability and &#x60;listingId&#x60; on reservations). (required)
     * @param  \DateTime $from Start of the window (inclusive), ISO &#x60;YYYY-MM-DD&#x60;. Required — missing/malformed returns 422. &#x60;startDate&#x60; and &#x60;start_date&#x60; are accepted as aliases. (required)
     * @param  \DateTime $to End of the window (inclusive), ISO &#x60;YYYY-MM-DD&#x60;. Required — missing/malformed returns 422. &#x60;endDate&#x60; and &#x60;end_date&#x60; are accepted as aliases, or give &#x60;number_of_days&#x60; instead. (required)
     * @param  int|null $number_of_days Window length in days counted from &#x60;from&#x60;, instead of &#x60;to&#x60; — the parameter &#x60;GET /v1/channels/booking/availability&#x60; takes. (optional)
     * @param  string|null $source &#x60;stored&#x60; (default): Repull&#39;s calendar. &#x60;channel&#x60;: Booking.com live, per rate plan. (optional, default to 'stored')
     * @param  bool|null $room_level With &#x60;source&#x3D;channel&#x60;: &#x60;false&#x60; asks Booking.com for its per-rate-plan read instead of the room-level one. (optional, default to true)
     * @param  string|null $include With &#x60;source&#x3D;channel&#x60;, &#x60;include&#x3D;channel_data&#x60; adds Booking.com&#39;s answer as it came, under &#x60;channelData&#x60;. (optional)
     * @param  string|null $channel With &#x60;source&#x3D;channel&#x60;: which channel to read, when the listing is on both Booking.com and Vrbo. (optional)
     * @param  string|null $vrbo_listing_number With &#x60;source&#x3D;channel&#x60; on Vrbo, and with &#x60;channels: [\&quot;vrbo\&quot;]&#x60; writes: the Vrbo listing number, when the listing is linked to more than one Vrbo unit. (optional)
     * @param  string|null $hotel_id With &#x60;source&#x3D;channel&#x60;: the Booking.com property, when the listing is published under several. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getAvailability'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getAvailabilityAsyncWithHttpInfo(
        int $property_id,
        \DateTime $from,
        \DateTime $to,
        ?int $number_of_days = null,
        ?string $source = 'stored',
        ?bool $room_level = true,
        ?string $include = null,
        ?string $channel = null,
        ?string $vrbo_listing_number = null,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getAvailability'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\GetAvailability200Response';
        $request = $this->getAvailabilityRequest($property_id, $from, $to, $number_of_days, $source, $room_level, $include, $channel, $vrbo_listing_number, $hotel_id, $contentType);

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
     * Create request for operation 'getAvailability'
     *
     * @param  int $property_id Repull property id (equal to &#x60;listings.id&#x60;; the same integer used as &#x60;propertyId&#x60; on availability and &#x60;listingId&#x60; on reservations). (required)
     * @param  \DateTime $from Start of the window (inclusive), ISO &#x60;YYYY-MM-DD&#x60;. Required — missing/malformed returns 422. &#x60;startDate&#x60; and &#x60;start_date&#x60; are accepted as aliases. (required)
     * @param  \DateTime $to End of the window (inclusive), ISO &#x60;YYYY-MM-DD&#x60;. Required — missing/malformed returns 422. &#x60;endDate&#x60; and &#x60;end_date&#x60; are accepted as aliases, or give &#x60;number_of_days&#x60; instead. (required)
     * @param  int|null $number_of_days Window length in days counted from &#x60;from&#x60;, instead of &#x60;to&#x60; — the parameter &#x60;GET /v1/channels/booking/availability&#x60; takes. (optional)
     * @param  string|null $source &#x60;stored&#x60; (default): Repull&#39;s calendar. &#x60;channel&#x60;: Booking.com live, per rate plan. (optional, default to 'stored')
     * @param  bool|null $room_level With &#x60;source&#x3D;channel&#x60;: &#x60;false&#x60; asks Booking.com for its per-rate-plan read instead of the room-level one. (optional, default to true)
     * @param  string|null $include With &#x60;source&#x3D;channel&#x60;, &#x60;include&#x3D;channel_data&#x60; adds Booking.com&#39;s answer as it came, under &#x60;channelData&#x60;. (optional)
     * @param  string|null $channel With &#x60;source&#x3D;channel&#x60;: which channel to read, when the listing is on both Booking.com and Vrbo. (optional)
     * @param  string|null $vrbo_listing_number With &#x60;source&#x3D;channel&#x60; on Vrbo, and with &#x60;channels: [\&quot;vrbo\&quot;]&#x60; writes: the Vrbo listing number, when the listing is linked to more than one Vrbo unit. (optional)
     * @param  string|null $hotel_id With &#x60;source&#x3D;channel&#x60;: the Booking.com property, when the listing is published under several. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getAvailability'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function getAvailabilityRequest(
        int $property_id,
        \DateTime $from,
        \DateTime $to,
        ?int $number_of_days = null,
        ?string $source = 'stored',
        ?bool $room_level = true,
        ?string $include = null,
        ?string $channel = null,
        ?string $vrbo_listing_number = null,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getAvailability'][0]
    ): Request
    {

        // verify the required parameter 'property_id' is set
        if ($property_id === null || (is_array($property_id) && count($property_id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $property_id when calling getAvailability'
            );
        }

        // verify the required parameter 'from' is set
        if ($from === null || (is_array($from) && count($from) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $from when calling getAvailability'
            );
        }

        // verify the required parameter 'to' is set
        if ($to === null || (is_array($to) && count($to) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $to when calling getAvailability'
            );
        }

        if ($number_of_days !== null && $number_of_days > 366) {
            throw new InvalidArgumentException('invalid value for "$number_of_days" when calling AvailabilityApi.getAvailability, must be smaller than or equal to 366.');
        }
        if ($number_of_days !== null && $number_of_days < 1) {
            throw new InvalidArgumentException('invalid value for "$number_of_days" when calling AvailabilityApi.getAvailability, must be bigger than or equal to 1.');
        }
        







        $resourcePath = '/v1/availability/{propertyId}';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $from,
            'from', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            true, // required
            'date' // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $to,
            'to', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            true, // required
            'date' // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $number_of_days,
            'number_of_days', // param base name
            'integer', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $source,
            'source', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $room_level,
            'room_level', // param base name
            'boolean', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $include,
            'include', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $channel,
            'channel', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $vrbo_listing_number,
            'vrboListingNumber', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $hotel_id,
            'hotel_id', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);


        // path params
        if ($property_id !== null) {
            $resourcePath = str_replace(
                '{propertyId}',
                ObjectSerializer::toPathValue($property_id),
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
     * Operation getAvailabilityJob
     *
     * Get a channel calendar write job
     *
     * @param  int $property_id property_id (required)
     * @param  string $job_id The &#x60;jobId&#x60; the write returned. (required)
     * @param  string|null $vrbo_listing_number The Vrbo listing number, when the listing is linked to more than one Vrbo unit. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getAvailabilityJob'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\GetAvailabilityJob200Response|\Repull\Model\Error
     */
    public function getAvailabilityJob(
        int $property_id,
        string $job_id,
        ?string $vrbo_listing_number = null,
        string $contentType = self::contentTypes['getAvailabilityJob'][0]
    ): \Repull\Model\GetAvailabilityJob200Response|\Repull\Model\Error
    {
        list($response) = $this->getAvailabilityJobWithHttpInfo($property_id, $job_id, $vrbo_listing_number, $contentType);
        return $response;
    }

    /**
     * Operation getAvailabilityJobWithHttpInfo
     *
     * Get a channel calendar write job
     *
     * @param  int $property_id (required)
     * @param  string $job_id The &#x60;jobId&#x60; the write returned. (required)
     * @param  string|null $vrbo_listing_number The Vrbo listing number, when the listing is linked to more than one Vrbo unit. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getAvailabilityJob'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\GetAvailabilityJob200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function getAvailabilityJobWithHttpInfo(
        int $property_id,
        string $job_id,
        ?string $vrbo_listing_number = null,
        string $contentType = self::contentTypes['getAvailabilityJob'][0]
    ): array
    {
        $request = $this->getAvailabilityJobRequest($property_id, $job_id, $vrbo_listing_number, $contentType);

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
                        '\Repull\Model\GetAvailabilityJob200Response',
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
                '\Repull\Model\GetAvailabilityJob200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\GetAvailabilityJob200Response',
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
     * Operation getAvailabilityJobAsync
     *
     * Get a channel calendar write job
     *
     * @param  int $property_id (required)
     * @param  string $job_id The &#x60;jobId&#x60; the write returned. (required)
     * @param  string|null $vrbo_listing_number The Vrbo listing number, when the listing is linked to more than one Vrbo unit. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getAvailabilityJob'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getAvailabilityJobAsync(
        int $property_id,
        string $job_id,
        ?string $vrbo_listing_number = null,
        string $contentType = self::contentTypes['getAvailabilityJob'][0]
    ): PromiseInterface
    {
        return $this->getAvailabilityJobAsyncWithHttpInfo($property_id, $job_id, $vrbo_listing_number, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation getAvailabilityJobAsyncWithHttpInfo
     *
     * Get a channel calendar write job
     *
     * @param  int $property_id (required)
     * @param  string $job_id The &#x60;jobId&#x60; the write returned. (required)
     * @param  string|null $vrbo_listing_number The Vrbo listing number, when the listing is linked to more than one Vrbo unit. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getAvailabilityJob'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getAvailabilityJobAsyncWithHttpInfo(
        int $property_id,
        string $job_id,
        ?string $vrbo_listing_number = null,
        string $contentType = self::contentTypes['getAvailabilityJob'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\GetAvailabilityJob200Response';
        $request = $this->getAvailabilityJobRequest($property_id, $job_id, $vrbo_listing_number, $contentType);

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
     * Create request for operation 'getAvailabilityJob'
     *
     * @param  int $property_id (required)
     * @param  string $job_id The &#x60;jobId&#x60; the write returned. (required)
     * @param  string|null $vrbo_listing_number The Vrbo listing number, when the listing is linked to more than one Vrbo unit. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getAvailabilityJob'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function getAvailabilityJobRequest(
        int $property_id,
        string $job_id,
        ?string $vrbo_listing_number = null,
        string $contentType = self::contentTypes['getAvailabilityJob'][0]
    ): Request
    {

        // verify the required parameter 'property_id' is set
        if ($property_id === null || (is_array($property_id) && count($property_id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $property_id when calling getAvailabilityJob'
            );
        }

        // verify the required parameter 'job_id' is set
        if ($job_id === null || (is_array($job_id) && count($job_id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $job_id when calling getAvailabilityJob'
            );
        }



        $resourcePath = '/v1/availability/{propertyId}/jobs/{jobId}';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $vrbo_listing_number,
            'vrboListingNumber', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);


        // path params
        if ($property_id !== null) {
            $resourcePath = str_replace(
                '{propertyId}',
                ObjectSerializer::toPathValue($property_id),
                $resourcePath
            );
        }
        // path params
        if ($job_id !== null) {
            $resourcePath = str_replace(
                '{jobId}',
                ObjectSerializer::toPathValue($job_id),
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
     * Operation getListingBaseRates
     *
     * Get the listing&#39;s base rates (Vrbo)
     *
     * @param  string $id Repull listing id (numeric string) of a listing linked to Vrbo. (required)
     * @param  string|null $vrbo_listing_number The Vrbo listing number to work on, when the listing is linked to more than one Vrbo unit. (optional)
     * @param  \DateTime|null $from First night (default today). &#x60;start&#x60; is accepted. (optional)
     * @param  \DateTime|null $to Last night (default today + 13 days; at most 3 years). &#x60;end&#x60; is accepted. (optional)
     * @param  string|null $channel The channel whose base rates to read or write. Weekday base rates and stay discounts are Vrbo&#39;s; any other value is &#x60;422 channel_not_supported&#x60;. (optional, default to 'vrbo')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getListingBaseRates'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\GetVrboListingRates200Response|\Repull\Model\Error
     */
    public function getListingBaseRates(
        string $id,
        ?string $vrbo_listing_number = null,
        ?\DateTime $from = null,
        ?\DateTime $to = null,
        ?string $channel = 'vrbo',
        string $contentType = self::contentTypes['getListingBaseRates'][0]
    ): \Repull\Model\GetVrboListingRates200Response|\Repull\Model\Error
    {
        list($response) = $this->getListingBaseRatesWithHttpInfo($id, $vrbo_listing_number, $from, $to, $channel, $contentType);
        return $response;
    }

    /**
     * Operation getListingBaseRatesWithHttpInfo
     *
     * Get the listing&#39;s base rates (Vrbo)
     *
     * @param  string $id Repull listing id (numeric string) of a listing linked to Vrbo. (required)
     * @param  string|null $vrbo_listing_number The Vrbo listing number to work on, when the listing is linked to more than one Vrbo unit. (optional)
     * @param  \DateTime|null $from First night (default today). &#x60;start&#x60; is accepted. (optional)
     * @param  \DateTime|null $to Last night (default today + 13 days; at most 3 years). &#x60;end&#x60; is accepted. (optional)
     * @param  string|null $channel The channel whose base rates to read or write. Weekday base rates and stay discounts are Vrbo&#39;s; any other value is &#x60;422 channel_not_supported&#x60;. (optional, default to 'vrbo')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getListingBaseRates'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\GetVrboListingRates200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function getListingBaseRatesWithHttpInfo(
        string $id,
        ?string $vrbo_listing_number = null,
        ?\DateTime $from = null,
        ?\DateTime $to = null,
        ?string $channel = 'vrbo',
        string $contentType = self::contentTypes['getListingBaseRates'][0]
    ): array
    {
        $request = $this->getListingBaseRatesRequest($id, $vrbo_listing_number, $from, $to, $channel, $contentType);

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
                        '\Repull\Model\GetVrboListingRates200Response',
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
                case 500:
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
                case 503:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 504:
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
                '\Repull\Model\GetVrboListingRates200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\GetVrboListingRates200Response',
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
                case 500:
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
                case 503:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 504:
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
     * Operation getListingBaseRatesAsync
     *
     * Get the listing&#39;s base rates (Vrbo)
     *
     * @param  string $id Repull listing id (numeric string) of a listing linked to Vrbo. (required)
     * @param  string|null $vrbo_listing_number The Vrbo listing number to work on, when the listing is linked to more than one Vrbo unit. (optional)
     * @param  \DateTime|null $from First night (default today). &#x60;start&#x60; is accepted. (optional)
     * @param  \DateTime|null $to Last night (default today + 13 days; at most 3 years). &#x60;end&#x60; is accepted. (optional)
     * @param  string|null $channel The channel whose base rates to read or write. Weekday base rates and stay discounts are Vrbo&#39;s; any other value is &#x60;422 channel_not_supported&#x60;. (optional, default to 'vrbo')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getListingBaseRates'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getListingBaseRatesAsync(
        string $id,
        ?string $vrbo_listing_number = null,
        ?\DateTime $from = null,
        ?\DateTime $to = null,
        ?string $channel = 'vrbo',
        string $contentType = self::contentTypes['getListingBaseRates'][0]
    ): PromiseInterface
    {
        return $this->getListingBaseRatesAsyncWithHttpInfo($id, $vrbo_listing_number, $from, $to, $channel, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation getListingBaseRatesAsyncWithHttpInfo
     *
     * Get the listing&#39;s base rates (Vrbo)
     *
     * @param  string $id Repull listing id (numeric string) of a listing linked to Vrbo. (required)
     * @param  string|null $vrbo_listing_number The Vrbo listing number to work on, when the listing is linked to more than one Vrbo unit. (optional)
     * @param  \DateTime|null $from First night (default today). &#x60;start&#x60; is accepted. (optional)
     * @param  \DateTime|null $to Last night (default today + 13 days; at most 3 years). &#x60;end&#x60; is accepted. (optional)
     * @param  string|null $channel The channel whose base rates to read or write. Weekday base rates and stay discounts are Vrbo&#39;s; any other value is &#x60;422 channel_not_supported&#x60;. (optional, default to 'vrbo')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getListingBaseRates'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getListingBaseRatesAsyncWithHttpInfo(
        string $id,
        ?string $vrbo_listing_number = null,
        ?\DateTime $from = null,
        ?\DateTime $to = null,
        ?string $channel = 'vrbo',
        string $contentType = self::contentTypes['getListingBaseRates'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\GetVrboListingRates200Response';
        $request = $this->getListingBaseRatesRequest($id, $vrbo_listing_number, $from, $to, $channel, $contentType);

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
     * Create request for operation 'getListingBaseRates'
     *
     * @param  string $id Repull listing id (numeric string) of a listing linked to Vrbo. (required)
     * @param  string|null $vrbo_listing_number The Vrbo listing number to work on, when the listing is linked to more than one Vrbo unit. (optional)
     * @param  \DateTime|null $from First night (default today). &#x60;start&#x60; is accepted. (optional)
     * @param  \DateTime|null $to Last night (default today + 13 days; at most 3 years). &#x60;end&#x60; is accepted. (optional)
     * @param  string|null $channel The channel whose base rates to read or write. Weekday base rates and stay discounts are Vrbo&#39;s; any other value is &#x60;422 channel_not_supported&#x60;. (optional, default to 'vrbo')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getListingBaseRates'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function getListingBaseRatesRequest(
        string $id,
        ?string $vrbo_listing_number = null,
        ?\DateTime $from = null,
        ?\DateTime $to = null,
        ?string $channel = 'vrbo',
        string $contentType = self::contentTypes['getListingBaseRates'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling getListingBaseRates'
            );
        }






        $resourcePath = '/v1/listings/{id}/base-rates';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $vrbo_listing_number,
            'vrboListingNumber', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $from,
            'from', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            'date' // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $to,
            'to', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            'date' // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $channel,
            'channel', // param base name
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
     * Operation listAvailability
     *
     * Get availability for several properties
     *
     * @param  string $listing_ids Comma-separated listing ids, at most 50. (required)
     * @param  \DateTime $from Start of the window (inclusive). &#x60;start_date&#x60; is accepted as an alias. (required)
     * @param  \DateTime $to End of the window (inclusive). &#x60;end_date&#x60; is accepted, or give &#x60;number_of_days&#x60;. (required)
     * @param  int|null $number_of_days Window length counted from &#x60;from&#x60;, instead of &#x60;to&#x60;. (optional)
     * @param  string|null $source &#x60;stored&#x60; (default): Repull&#39;s calendar. &#x60;channel&#x60;: Booking.com live, per rate plan. (optional, default to 'stored')
     * @param  bool|null $room_level With &#x60;source&#x3D;channel&#x60;: &#x60;false&#x60; asks Booking.com for its per-rate-plan read. (optional, default to true)
     * @param  string|null $include With &#x60;source&#x3D;channel&#x60;: add Booking.com&#39;s answer as it came. (optional)
     * @param  string|null $hotel_id With &#x60;source&#x3D;channel&#x60;: the Booking.com property, when a listing is published under several. (optional)
     * @param  string|null $channel With &#x60;source&#x3D;channel&#x60;: which channel to read for a listing on both Booking.com and Vrbo. Without it, such a listing is reported in &#x60;errors[]&#x60; (&#x60;ambiguous_channel&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listAvailability'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\ListAvailability200Response|\Repull\Model\Error
     */
    public function listAvailability(
        string $listing_ids,
        \DateTime $from,
        \DateTime $to,
        ?int $number_of_days = null,
        ?string $source = 'stored',
        ?bool $room_level = true,
        ?string $include = null,
        ?string $hotel_id = null,
        ?string $channel = null,
        string $contentType = self::contentTypes['listAvailability'][0]
    ): \Repull\Model\ListAvailability200Response|\Repull\Model\Error
    {
        list($response) = $this->listAvailabilityWithHttpInfo($listing_ids, $from, $to, $number_of_days, $source, $room_level, $include, $hotel_id, $channel, $contentType);
        return $response;
    }

    /**
     * Operation listAvailabilityWithHttpInfo
     *
     * Get availability for several properties
     *
     * @param  string $listing_ids Comma-separated listing ids, at most 50. (required)
     * @param  \DateTime $from Start of the window (inclusive). &#x60;start_date&#x60; is accepted as an alias. (required)
     * @param  \DateTime $to End of the window (inclusive). &#x60;end_date&#x60; is accepted, or give &#x60;number_of_days&#x60;. (required)
     * @param  int|null $number_of_days Window length counted from &#x60;from&#x60;, instead of &#x60;to&#x60;. (optional)
     * @param  string|null $source &#x60;stored&#x60; (default): Repull&#39;s calendar. &#x60;channel&#x60;: Booking.com live, per rate plan. (optional, default to 'stored')
     * @param  bool|null $room_level With &#x60;source&#x3D;channel&#x60;: &#x60;false&#x60; asks Booking.com for its per-rate-plan read. (optional, default to true)
     * @param  string|null $include With &#x60;source&#x3D;channel&#x60;: add Booking.com&#39;s answer as it came. (optional)
     * @param  string|null $hotel_id With &#x60;source&#x3D;channel&#x60;: the Booking.com property, when a listing is published under several. (optional)
     * @param  string|null $channel With &#x60;source&#x3D;channel&#x60;: which channel to read for a listing on both Booking.com and Vrbo. Without it, such a listing is reported in &#x60;errors[]&#x60; (&#x60;ambiguous_channel&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listAvailability'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\ListAvailability200Response|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function listAvailabilityWithHttpInfo(
        string $listing_ids,
        \DateTime $from,
        \DateTime $to,
        ?int $number_of_days = null,
        ?string $source = 'stored',
        ?bool $room_level = true,
        ?string $include = null,
        ?string $hotel_id = null,
        ?string $channel = null,
        string $contentType = self::contentTypes['listAvailability'][0]
    ): array
    {
        $request = $this->listAvailabilityRequest($listing_ids, $from, $to, $number_of_days, $source, $room_level, $include, $hotel_id, $channel, $contentType);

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
                        '\Repull\Model\ListAvailability200Response',
                        $request,
                        $response,
                    );
                case 401:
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
                '\Repull\Model\ListAvailability200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\ListAvailability200Response',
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
     * Operation listAvailabilityAsync
     *
     * Get availability for several properties
     *
     * @param  string $listing_ids Comma-separated listing ids, at most 50. (required)
     * @param  \DateTime $from Start of the window (inclusive). &#x60;start_date&#x60; is accepted as an alias. (required)
     * @param  \DateTime $to End of the window (inclusive). &#x60;end_date&#x60; is accepted, or give &#x60;number_of_days&#x60;. (required)
     * @param  int|null $number_of_days Window length counted from &#x60;from&#x60;, instead of &#x60;to&#x60;. (optional)
     * @param  string|null $source &#x60;stored&#x60; (default): Repull&#39;s calendar. &#x60;channel&#x60;: Booking.com live, per rate plan. (optional, default to 'stored')
     * @param  bool|null $room_level With &#x60;source&#x3D;channel&#x60;: &#x60;false&#x60; asks Booking.com for its per-rate-plan read. (optional, default to true)
     * @param  string|null $include With &#x60;source&#x3D;channel&#x60;: add Booking.com&#39;s answer as it came. (optional)
     * @param  string|null $hotel_id With &#x60;source&#x3D;channel&#x60;: the Booking.com property, when a listing is published under several. (optional)
     * @param  string|null $channel With &#x60;source&#x3D;channel&#x60;: which channel to read for a listing on both Booking.com and Vrbo. Without it, such a listing is reported in &#x60;errors[]&#x60; (&#x60;ambiguous_channel&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listAvailability'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function listAvailabilityAsync(
        string $listing_ids,
        \DateTime $from,
        \DateTime $to,
        ?int $number_of_days = null,
        ?string $source = 'stored',
        ?bool $room_level = true,
        ?string $include = null,
        ?string $hotel_id = null,
        ?string $channel = null,
        string $contentType = self::contentTypes['listAvailability'][0]
    ): PromiseInterface
    {
        return $this->listAvailabilityAsyncWithHttpInfo($listing_ids, $from, $to, $number_of_days, $source, $room_level, $include, $hotel_id, $channel, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation listAvailabilityAsyncWithHttpInfo
     *
     * Get availability for several properties
     *
     * @param  string $listing_ids Comma-separated listing ids, at most 50. (required)
     * @param  \DateTime $from Start of the window (inclusive). &#x60;start_date&#x60; is accepted as an alias. (required)
     * @param  \DateTime $to End of the window (inclusive). &#x60;end_date&#x60; is accepted, or give &#x60;number_of_days&#x60;. (required)
     * @param  int|null $number_of_days Window length counted from &#x60;from&#x60;, instead of &#x60;to&#x60;. (optional)
     * @param  string|null $source &#x60;stored&#x60; (default): Repull&#39;s calendar. &#x60;channel&#x60;: Booking.com live, per rate plan. (optional, default to 'stored')
     * @param  bool|null $room_level With &#x60;source&#x3D;channel&#x60;: &#x60;false&#x60; asks Booking.com for its per-rate-plan read. (optional, default to true)
     * @param  string|null $include With &#x60;source&#x3D;channel&#x60;: add Booking.com&#39;s answer as it came. (optional)
     * @param  string|null $hotel_id With &#x60;source&#x3D;channel&#x60;: the Booking.com property, when a listing is published under several. (optional)
     * @param  string|null $channel With &#x60;source&#x3D;channel&#x60;: which channel to read for a listing on both Booking.com and Vrbo. Without it, such a listing is reported in &#x60;errors[]&#x60; (&#x60;ambiguous_channel&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listAvailability'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function listAvailabilityAsyncWithHttpInfo(
        string $listing_ids,
        \DateTime $from,
        \DateTime $to,
        ?int $number_of_days = null,
        ?string $source = 'stored',
        ?bool $room_level = true,
        ?string $include = null,
        ?string $hotel_id = null,
        ?string $channel = null,
        string $contentType = self::contentTypes['listAvailability'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\ListAvailability200Response';
        $request = $this->listAvailabilityRequest($listing_ids, $from, $to, $number_of_days, $source, $room_level, $include, $hotel_id, $channel, $contentType);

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
     * Create request for operation 'listAvailability'
     *
     * @param  string $listing_ids Comma-separated listing ids, at most 50. (required)
     * @param  \DateTime $from Start of the window (inclusive). &#x60;start_date&#x60; is accepted as an alias. (required)
     * @param  \DateTime $to End of the window (inclusive). &#x60;end_date&#x60; is accepted, or give &#x60;number_of_days&#x60;. (required)
     * @param  int|null $number_of_days Window length counted from &#x60;from&#x60;, instead of &#x60;to&#x60;. (optional)
     * @param  string|null $source &#x60;stored&#x60; (default): Repull&#39;s calendar. &#x60;channel&#x60;: Booking.com live, per rate plan. (optional, default to 'stored')
     * @param  bool|null $room_level With &#x60;source&#x3D;channel&#x60;: &#x60;false&#x60; asks Booking.com for its per-rate-plan read. (optional, default to true)
     * @param  string|null $include With &#x60;source&#x3D;channel&#x60;: add Booking.com&#39;s answer as it came. (optional)
     * @param  string|null $hotel_id With &#x60;source&#x3D;channel&#x60;: the Booking.com property, when a listing is published under several. (optional)
     * @param  string|null $channel With &#x60;source&#x3D;channel&#x60;: which channel to read for a listing on both Booking.com and Vrbo. Without it, such a listing is reported in &#x60;errors[]&#x60; (&#x60;ambiguous_channel&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listAvailability'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function listAvailabilityRequest(
        string $listing_ids,
        \DateTime $from,
        \DateTime $to,
        ?int $number_of_days = null,
        ?string $source = 'stored',
        ?bool $room_level = true,
        ?string $include = null,
        ?string $hotel_id = null,
        ?string $channel = null,
        string $contentType = self::contentTypes['listAvailability'][0]
    ): Request
    {

        // verify the required parameter 'listing_ids' is set
        if ($listing_ids === null || (is_array($listing_ids) && count($listing_ids) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $listing_ids when calling listAvailability'
            );
        }

        // verify the required parameter 'from' is set
        if ($from === null || (is_array($from) && count($from) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $from when calling listAvailability'
            );
        }

        // verify the required parameter 'to' is set
        if ($to === null || (is_array($to) && count($to) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $to when calling listAvailability'
            );
        }

        if ($number_of_days !== null && $number_of_days > 366) {
            throw new InvalidArgumentException('invalid value for "$number_of_days" when calling AvailabilityApi.listAvailability, must be smaller than or equal to 366.');
        }
        if ($number_of_days !== null && $number_of_days < 1) {
            throw new InvalidArgumentException('invalid value for "$number_of_days" when calling AvailabilityApi.listAvailability, must be bigger than or equal to 1.');
        }
        






        $resourcePath = '/v1/availability';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $listing_ids,
            'listing_ids', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            true, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $from,
            'from', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            true, // required
            'date' // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $to,
            'to', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            true, // required
            'date' // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $number_of_days,
            'number_of_days', // param base name
            'integer', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $source,
            'source', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $room_level,
            'room_level', // param base name
            'boolean', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $include,
            'include', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $hotel_id,
            'hotel_id', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $channel,
            'channel', // param base name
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
     * Operation updateAvailability
     *
     * Set prices, block or unblock dates
     *
     * @param  int $property_id property_id (required)
     * @param  \Repull\Model\UpdateAvailabilityRequest $update_availability_request update_availability_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateAvailability'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\UpdateAvailability200Response|\Repull\Model\VrboCalendarJobQueued|\Repull\Model\Error
     */
    public function updateAvailability(
        int $property_id,
        \Repull\Model\UpdateAvailabilityRequest $update_availability_request,
        string $contentType = self::contentTypes['updateAvailability'][0]
    ): \Repull\Model\UpdateAvailability200Response|\Repull\Model\VrboCalendarJobQueued|\Repull\Model\Error
    {
        list($response) = $this->updateAvailabilityWithHttpInfo($property_id, $update_availability_request, $contentType);
        return $response;
    }

    /**
     * Operation updateAvailabilityWithHttpInfo
     *
     * Set prices, block or unblock dates
     *
     * @param  int $property_id (required)
     * @param  \Repull\Model\UpdateAvailabilityRequest $update_availability_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateAvailability'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\UpdateAvailability200Response|\Repull\Model\VrboCalendarJobQueued|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function updateAvailabilityWithHttpInfo(
        int $property_id,
        \Repull\Model\UpdateAvailabilityRequest $update_availability_request,
        string $contentType = self::contentTypes['updateAvailability'][0]
    ): array
    {
        $request = $this->updateAvailabilityRequest($property_id, $update_availability_request, $contentType);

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
                        '\Repull\Model\UpdateAvailability200Response',
                        $request,
                        $response,
                    );
                case 202:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\VrboCalendarJobQueued',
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
                '\Repull\Model\UpdateAvailability200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\UpdateAvailability200Response',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 202:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\VrboCalendarJobQueued',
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
     * Operation updateAvailabilityAsync
     *
     * Set prices, block or unblock dates
     *
     * @param  int $property_id (required)
     * @param  \Repull\Model\UpdateAvailabilityRequest $update_availability_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateAvailability'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function updateAvailabilityAsync(
        int $property_id,
        \Repull\Model\UpdateAvailabilityRequest $update_availability_request,
        string $contentType = self::contentTypes['updateAvailability'][0]
    ): PromiseInterface
    {
        return $this->updateAvailabilityAsyncWithHttpInfo($property_id, $update_availability_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation updateAvailabilityAsyncWithHttpInfo
     *
     * Set prices, block or unblock dates
     *
     * @param  int $property_id (required)
     * @param  \Repull\Model\UpdateAvailabilityRequest $update_availability_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateAvailability'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function updateAvailabilityAsyncWithHttpInfo(
        int $property_id,
        \Repull\Model\UpdateAvailabilityRequest $update_availability_request,
        string $contentType = self::contentTypes['updateAvailability'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\UpdateAvailability200Response';
        $request = $this->updateAvailabilityRequest($property_id, $update_availability_request, $contentType);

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
     * Create request for operation 'updateAvailability'
     *
     * @param  int $property_id (required)
     * @param  \Repull\Model\UpdateAvailabilityRequest $update_availability_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateAvailability'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function updateAvailabilityRequest(
        int $property_id,
        \Repull\Model\UpdateAvailabilityRequest $update_availability_request,
        string $contentType = self::contentTypes['updateAvailability'][0]
    ): Request
    {

        // verify the required parameter 'property_id' is set
        if ($property_id === null || (is_array($property_id) && count($property_id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $property_id when calling updateAvailability'
            );
        }

        // verify the required parameter 'update_availability_request' is set
        if ($update_availability_request === null || (is_array($update_availability_request) && count($update_availability_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $update_availability_request when calling updateAvailability'
            );
        }


        $resourcePath = '/v1/availability/{propertyId}';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;



        // path params
        if ($property_id !== null) {
            $resourcePath = str_replace(
                '{propertyId}',
                ObjectSerializer::toPathValue($property_id),
                $resourcePath
            );
        }


        $headers = $this->headerSelector->selectHeaders(
            ['application/json', ],
            $contentType,
            $multipart
        );

        // for model (json/xml)
        if (isset($update_availability_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($update_availability_request));
            } else {
                $httpBody = $update_availability_request;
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
     * Operation updateListingBaseRates
     *
     * Set the listing&#39;s base rates (Vrbo)
     *
     * @param  string $id Repull listing id (numeric string) of a listing linked to Vrbo. (required)
     * @param  \Repull\Model\UpdateListingBaseRatesRequest $update_listing_base_rates_request update_listing_base_rates_request (required)
     * @param  string|null $vrbo_listing_number The Vrbo listing number to work on, when the listing is linked to more than one Vrbo unit. (optional)
     * @param  string|null $channel The channel whose base rates to read or write. Weekday base rates and stay discounts are Vrbo&#39;s; any other value is &#x60;422 channel_not_supported&#x60;. (optional, default to 'vrbo')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateListingBaseRates'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\UpdateVrboListingRates200Response|\Repull\Model\Error
     */
    public function updateListingBaseRates(
        string $id,
        \Repull\Model\UpdateListingBaseRatesRequest $update_listing_base_rates_request,
        ?string $vrbo_listing_number = null,
        ?string $channel = 'vrbo',
        string $contentType = self::contentTypes['updateListingBaseRates'][0]
    ): \Repull\Model\UpdateVrboListingRates200Response|\Repull\Model\Error
    {
        list($response) = $this->updateListingBaseRatesWithHttpInfo($id, $update_listing_base_rates_request, $vrbo_listing_number, $channel, $contentType);
        return $response;
    }

    /**
     * Operation updateListingBaseRatesWithHttpInfo
     *
     * Set the listing&#39;s base rates (Vrbo)
     *
     * @param  string $id Repull listing id (numeric string) of a listing linked to Vrbo. (required)
     * @param  \Repull\Model\UpdateListingBaseRatesRequest $update_listing_base_rates_request (required)
     * @param  string|null $vrbo_listing_number The Vrbo listing number to work on, when the listing is linked to more than one Vrbo unit. (optional)
     * @param  string|null $channel The channel whose base rates to read or write. Weekday base rates and stay discounts are Vrbo&#39;s; any other value is &#x60;422 channel_not_supported&#x60;. (optional, default to 'vrbo')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateListingBaseRates'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\UpdateVrboListingRates200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function updateListingBaseRatesWithHttpInfo(
        string $id,
        \Repull\Model\UpdateListingBaseRatesRequest $update_listing_base_rates_request,
        ?string $vrbo_listing_number = null,
        ?string $channel = 'vrbo',
        string $contentType = self::contentTypes['updateListingBaseRates'][0]
    ): array
    {
        $request = $this->updateListingBaseRatesRequest($id, $update_listing_base_rates_request, $vrbo_listing_number, $channel, $contentType);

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
                        '\Repull\Model\UpdateVrboListingRates200Response',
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
                case 500:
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
                case 503:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 504:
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
                '\Repull\Model\UpdateVrboListingRates200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\UpdateVrboListingRates200Response',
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
                case 500:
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
                case 503:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 504:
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
     * Operation updateListingBaseRatesAsync
     *
     * Set the listing&#39;s base rates (Vrbo)
     *
     * @param  string $id Repull listing id (numeric string) of a listing linked to Vrbo. (required)
     * @param  \Repull\Model\UpdateListingBaseRatesRequest $update_listing_base_rates_request (required)
     * @param  string|null $vrbo_listing_number The Vrbo listing number to work on, when the listing is linked to more than one Vrbo unit. (optional)
     * @param  string|null $channel The channel whose base rates to read or write. Weekday base rates and stay discounts are Vrbo&#39;s; any other value is &#x60;422 channel_not_supported&#x60;. (optional, default to 'vrbo')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateListingBaseRates'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function updateListingBaseRatesAsync(
        string $id,
        \Repull\Model\UpdateListingBaseRatesRequest $update_listing_base_rates_request,
        ?string $vrbo_listing_number = null,
        ?string $channel = 'vrbo',
        string $contentType = self::contentTypes['updateListingBaseRates'][0]
    ): PromiseInterface
    {
        return $this->updateListingBaseRatesAsyncWithHttpInfo($id, $update_listing_base_rates_request, $vrbo_listing_number, $channel, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation updateListingBaseRatesAsyncWithHttpInfo
     *
     * Set the listing&#39;s base rates (Vrbo)
     *
     * @param  string $id Repull listing id (numeric string) of a listing linked to Vrbo. (required)
     * @param  \Repull\Model\UpdateListingBaseRatesRequest $update_listing_base_rates_request (required)
     * @param  string|null $vrbo_listing_number The Vrbo listing number to work on, when the listing is linked to more than one Vrbo unit. (optional)
     * @param  string|null $channel The channel whose base rates to read or write. Weekday base rates and stay discounts are Vrbo&#39;s; any other value is &#x60;422 channel_not_supported&#x60;. (optional, default to 'vrbo')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateListingBaseRates'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function updateListingBaseRatesAsyncWithHttpInfo(
        string $id,
        \Repull\Model\UpdateListingBaseRatesRequest $update_listing_base_rates_request,
        ?string $vrbo_listing_number = null,
        ?string $channel = 'vrbo',
        string $contentType = self::contentTypes['updateListingBaseRates'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\UpdateVrboListingRates200Response';
        $request = $this->updateListingBaseRatesRequest($id, $update_listing_base_rates_request, $vrbo_listing_number, $channel, $contentType);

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
     * Create request for operation 'updateListingBaseRates'
     *
     * @param  string $id Repull listing id (numeric string) of a listing linked to Vrbo. (required)
     * @param  \Repull\Model\UpdateListingBaseRatesRequest $update_listing_base_rates_request (required)
     * @param  string|null $vrbo_listing_number The Vrbo listing number to work on, when the listing is linked to more than one Vrbo unit. (optional)
     * @param  string|null $channel The channel whose base rates to read or write. Weekday base rates and stay discounts are Vrbo&#39;s; any other value is &#x60;422 channel_not_supported&#x60;. (optional, default to 'vrbo')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateListingBaseRates'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function updateListingBaseRatesRequest(
        string $id,
        \Repull\Model\UpdateListingBaseRatesRequest $update_listing_base_rates_request,
        ?string $vrbo_listing_number = null,
        ?string $channel = 'vrbo',
        string $contentType = self::contentTypes['updateListingBaseRates'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling updateListingBaseRates'
            );
        }

        // verify the required parameter 'update_listing_base_rates_request' is set
        if ($update_listing_base_rates_request === null || (is_array($update_listing_base_rates_request) && count($update_listing_base_rates_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $update_listing_base_rates_request when calling updateListingBaseRates'
            );
        }




        $resourcePath = '/v1/listings/{id}/base-rates';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $vrbo_listing_number,
            'vrboListingNumber', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $channel,
            'channel', // param base name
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
        if (isset($update_listing_base_rates_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($update_listing_base_rates_request));
            } else {
                $httpBody = $update_listing_base_rates_request;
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
