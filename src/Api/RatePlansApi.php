<?php
/**
 * RatePlansApi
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
 * RatePlansApi Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 */
class RatePlansApi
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
        'createListingRatePlan' => [
            'application/json',
        ],
        'deactivateListingRatePlan' => [
            'application/json',
        ],
        'getListingRatePlan' => [
            'application/json',
        ],
        'getListingRatePlanCatalog' => [
            'application/json',
        ],
        'listListingRatePlans' => [
            'application/json',
        ],
        'updateListingRatePlan' => [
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
     * Operation createListingRatePlan
     *
     * Create a rate plan
     *
     * @param  int $id Listing ID (required)
     * @param  \Repull\Model\RatePlanCreateRequest $rate_plan_create_request rate_plan_create_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['createListingRatePlan'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\RatePlanResponse|\Repull\Model\Error|null
     */
    public function createListingRatePlan(
        int $id,
        \Repull\Model\RatePlanCreateRequest $rate_plan_create_request,
        string $contentType = self::contentTypes['createListingRatePlan'][0]
    ): \Repull\Model\RatePlanResponse|\Repull\Model\Error|null
    {
        list($response) = $this->createListingRatePlanWithHttpInfo($id, $rate_plan_create_request, $contentType);
        return $response;
    }

    /**
     * Operation createListingRatePlanWithHttpInfo
     *
     * Create a rate plan
     *
     * @param  int $id Listing ID (required)
     * @param  \Repull\Model\RatePlanCreateRequest $rate_plan_create_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['createListingRatePlan'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\RatePlanResponse|\Repull\Model\RatePlanResponse|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function createListingRatePlanWithHttpInfo(
        int $id,
        \Repull\Model\RatePlanCreateRequest $rate_plan_create_request,
        string $contentType = self::contentTypes['createListingRatePlan'][0]
    ): array
    {
        $request = $this->createListingRatePlanRequest($id, $rate_plan_create_request, $contentType);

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
                        '\Repull\Model\RatePlanResponse',
                        $request,
                        $response,
                    );
                case 201:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\RatePlanResponse',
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
                '\Repull\Model\RatePlanResponse',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\RatePlanResponse',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 201:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\RatePlanResponse',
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
     * Operation createListingRatePlanAsync
     *
     * Create a rate plan
     *
     * @param  int $id Listing ID (required)
     * @param  \Repull\Model\RatePlanCreateRequest $rate_plan_create_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['createListingRatePlan'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function createListingRatePlanAsync(
        int $id,
        \Repull\Model\RatePlanCreateRequest $rate_plan_create_request,
        string $contentType = self::contentTypes['createListingRatePlan'][0]
    ): PromiseInterface
    {
        return $this->createListingRatePlanAsyncWithHttpInfo($id, $rate_plan_create_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation createListingRatePlanAsyncWithHttpInfo
     *
     * Create a rate plan
     *
     * @param  int $id Listing ID (required)
     * @param  \Repull\Model\RatePlanCreateRequest $rate_plan_create_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['createListingRatePlan'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function createListingRatePlanAsyncWithHttpInfo(
        int $id,
        \Repull\Model\RatePlanCreateRequest $rate_plan_create_request,
        string $contentType = self::contentTypes['createListingRatePlan'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\RatePlanResponse';
        $request = $this->createListingRatePlanRequest($id, $rate_plan_create_request, $contentType);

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
     * Create request for operation 'createListingRatePlan'
     *
     * @param  int $id Listing ID (required)
     * @param  \Repull\Model\RatePlanCreateRequest $rate_plan_create_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['createListingRatePlan'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function createListingRatePlanRequest(
        int $id,
        \Repull\Model\RatePlanCreateRequest $rate_plan_create_request,
        string $contentType = self::contentTypes['createListingRatePlan'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling createListingRatePlan'
            );
        }

        // verify the required parameter 'rate_plan_create_request' is set
        if ($rate_plan_create_request === null || (is_array($rate_plan_create_request) && count($rate_plan_create_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $rate_plan_create_request when calling createListingRatePlan'
            );
        }


        $resourcePath = '/v1/listings/{id}/rate-plans';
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
        if (isset($rate_plan_create_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($rate_plan_create_request));
            } else {
                $httpBody = $rate_plan_create_request;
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
     * Operation deactivateListingRatePlan
     *
     * Deactivate a rate plan
     *
     * @param  int $id Listing ID (required)
     * @param  string $rate_plan_id The plan&#39;s &#x60;id&#x60;, e.g. &#x60;booking:30000003&#x60; or &#x60;expedia:123&#x60;. A bare number works when the listing is on only one of the two channels. (required)
     * @param  string|null $property_id Booking.com property (Hotel ID), when the listing is on several. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['deactivateListingRatePlan'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\RatePlanResponse|\Repull\Model\Error|null
     */
    public function deactivateListingRatePlan(
        int $id,
        string $rate_plan_id,
        ?string $property_id = null,
        string $contentType = self::contentTypes['deactivateListingRatePlan'][0]
    ): \Repull\Model\RatePlanResponse|\Repull\Model\Error|null
    {
        list($response) = $this->deactivateListingRatePlanWithHttpInfo($id, $rate_plan_id, $property_id, $contentType);
        return $response;
    }

    /**
     * Operation deactivateListingRatePlanWithHttpInfo
     *
     * Deactivate a rate plan
     *
     * @param  int $id Listing ID (required)
     * @param  string $rate_plan_id The plan&#39;s &#x60;id&#x60;, e.g. &#x60;booking:30000003&#x60; or &#x60;expedia:123&#x60;. A bare number works when the listing is on only one of the two channels. (required)
     * @param  string|null $property_id Booking.com property (Hotel ID), when the listing is on several. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['deactivateListingRatePlan'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\RatePlanResponse|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function deactivateListingRatePlanWithHttpInfo(
        int $id,
        string $rate_plan_id,
        ?string $property_id = null,
        string $contentType = self::contentTypes['deactivateListingRatePlan'][0]
    ): array
    {
        $request = $this->deactivateListingRatePlanRequest($id, $rate_plan_id, $property_id, $contentType);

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
                        '\Repull\Model\RatePlanResponse',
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
                '\Repull\Model\RatePlanResponse',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\RatePlanResponse',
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
     * Operation deactivateListingRatePlanAsync
     *
     * Deactivate a rate plan
     *
     * @param  int $id Listing ID (required)
     * @param  string $rate_plan_id The plan&#39;s &#x60;id&#x60;, e.g. &#x60;booking:30000003&#x60; or &#x60;expedia:123&#x60;. A bare number works when the listing is on only one of the two channels. (required)
     * @param  string|null $property_id Booking.com property (Hotel ID), when the listing is on several. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['deactivateListingRatePlan'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function deactivateListingRatePlanAsync(
        int $id,
        string $rate_plan_id,
        ?string $property_id = null,
        string $contentType = self::contentTypes['deactivateListingRatePlan'][0]
    ): PromiseInterface
    {
        return $this->deactivateListingRatePlanAsyncWithHttpInfo($id, $rate_plan_id, $property_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation deactivateListingRatePlanAsyncWithHttpInfo
     *
     * Deactivate a rate plan
     *
     * @param  int $id Listing ID (required)
     * @param  string $rate_plan_id The plan&#39;s &#x60;id&#x60;, e.g. &#x60;booking:30000003&#x60; or &#x60;expedia:123&#x60;. A bare number works when the listing is on only one of the two channels. (required)
     * @param  string|null $property_id Booking.com property (Hotel ID), when the listing is on several. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['deactivateListingRatePlan'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function deactivateListingRatePlanAsyncWithHttpInfo(
        int $id,
        string $rate_plan_id,
        ?string $property_id = null,
        string $contentType = self::contentTypes['deactivateListingRatePlan'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\RatePlanResponse';
        $request = $this->deactivateListingRatePlanRequest($id, $rate_plan_id, $property_id, $contentType);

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
     * Create request for operation 'deactivateListingRatePlan'
     *
     * @param  int $id Listing ID (required)
     * @param  string $rate_plan_id The plan&#39;s &#x60;id&#x60;, e.g. &#x60;booking:30000003&#x60; or &#x60;expedia:123&#x60;. A bare number works when the listing is on only one of the two channels. (required)
     * @param  string|null $property_id Booking.com property (Hotel ID), when the listing is on several. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['deactivateListingRatePlan'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function deactivateListingRatePlanRequest(
        int $id,
        string $rate_plan_id,
        ?string $property_id = null,
        string $contentType = self::contentTypes['deactivateListingRatePlan'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling deactivateListingRatePlan'
            );
        }

        // verify the required parameter 'rate_plan_id' is set
        if ($rate_plan_id === null || (is_array($rate_plan_id) && count($rate_plan_id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $rate_plan_id when calling deactivateListingRatePlan'
            );
        }



        $resourcePath = '/v1/listings/{id}/rate-plans/{ratePlanId}';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $property_id,
            'propertyId', // param base name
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
        // path params
        if ($rate_plan_id !== null) {
            $resourcePath = str_replace(
                '{ratePlanId}',
                ObjectSerializer::toPathValue($rate_plan_id),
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
     * Operation getListingRatePlan
     *
     * Get a rate plan
     *
     * @param  int $id Listing ID (required)
     * @param  string $rate_plan_id The plan&#39;s &#x60;id&#x60;, e.g. &#x60;booking:30000003&#x60; or &#x60;expedia:123&#x60;. A bare number works when the listing is on only one of the two channels. (required)
     * @param  string|null $property_id Booking.com property (Hotel ID), when the listing is on several. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getListingRatePlan'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\RatePlanResponse|\Repull\Model\Error
     */
    public function getListingRatePlan(
        int $id,
        string $rate_plan_id,
        ?string $property_id = null,
        string $contentType = self::contentTypes['getListingRatePlan'][0]
    ): \Repull\Model\RatePlanResponse|\Repull\Model\Error
    {
        list($response) = $this->getListingRatePlanWithHttpInfo($id, $rate_plan_id, $property_id, $contentType);
        return $response;
    }

    /**
     * Operation getListingRatePlanWithHttpInfo
     *
     * Get a rate plan
     *
     * @param  int $id Listing ID (required)
     * @param  string $rate_plan_id The plan&#39;s &#x60;id&#x60;, e.g. &#x60;booking:30000003&#x60; or &#x60;expedia:123&#x60;. A bare number works when the listing is on only one of the two channels. (required)
     * @param  string|null $property_id Booking.com property (Hotel ID), when the listing is on several. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getListingRatePlan'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\RatePlanResponse|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function getListingRatePlanWithHttpInfo(
        int $id,
        string $rate_plan_id,
        ?string $property_id = null,
        string $contentType = self::contentTypes['getListingRatePlan'][0]
    ): array
    {
        $request = $this->getListingRatePlanRequest($id, $rate_plan_id, $property_id, $contentType);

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
                        '\Repull\Model\RatePlanResponse',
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
                '\Repull\Model\RatePlanResponse',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\RatePlanResponse',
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
     * Operation getListingRatePlanAsync
     *
     * Get a rate plan
     *
     * @param  int $id Listing ID (required)
     * @param  string $rate_plan_id The plan&#39;s &#x60;id&#x60;, e.g. &#x60;booking:30000003&#x60; or &#x60;expedia:123&#x60;. A bare number works when the listing is on only one of the two channels. (required)
     * @param  string|null $property_id Booking.com property (Hotel ID), when the listing is on several. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getListingRatePlan'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getListingRatePlanAsync(
        int $id,
        string $rate_plan_id,
        ?string $property_id = null,
        string $contentType = self::contentTypes['getListingRatePlan'][0]
    ): PromiseInterface
    {
        return $this->getListingRatePlanAsyncWithHttpInfo($id, $rate_plan_id, $property_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation getListingRatePlanAsyncWithHttpInfo
     *
     * Get a rate plan
     *
     * @param  int $id Listing ID (required)
     * @param  string $rate_plan_id The plan&#39;s &#x60;id&#x60;, e.g. &#x60;booking:30000003&#x60; or &#x60;expedia:123&#x60;. A bare number works when the listing is on only one of the two channels. (required)
     * @param  string|null $property_id Booking.com property (Hotel ID), when the listing is on several. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getListingRatePlan'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getListingRatePlanAsyncWithHttpInfo(
        int $id,
        string $rate_plan_id,
        ?string $property_id = null,
        string $contentType = self::contentTypes['getListingRatePlan'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\RatePlanResponse';
        $request = $this->getListingRatePlanRequest($id, $rate_plan_id, $property_id, $contentType);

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
     * Create request for operation 'getListingRatePlan'
     *
     * @param  int $id Listing ID (required)
     * @param  string $rate_plan_id The plan&#39;s &#x60;id&#x60;, e.g. &#x60;booking:30000003&#x60; or &#x60;expedia:123&#x60;. A bare number works when the listing is on only one of the two channels. (required)
     * @param  string|null $property_id Booking.com property (Hotel ID), when the listing is on several. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getListingRatePlan'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function getListingRatePlanRequest(
        int $id,
        string $rate_plan_id,
        ?string $property_id = null,
        string $contentType = self::contentTypes['getListingRatePlan'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling getListingRatePlan'
            );
        }

        // verify the required parameter 'rate_plan_id' is set
        if ($rate_plan_id === null || (is_array($rate_plan_id) && count($rate_plan_id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $rate_plan_id when calling getListingRatePlan'
            );
        }



        $resourcePath = '/v1/listings/{id}/rate-plans/{ratePlanId}';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $property_id,
            'propertyId', // param base name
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
        // path params
        if ($rate_plan_id !== null) {
            $resourcePath = str_replace(
                '{ratePlanId}',
                ObjectSerializer::toPathValue($rate_plan_id),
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
     * Operation getListingRatePlanCatalog
     *
     * Rate plan catalog
     *
     * @param  int $id Listing ID (required)
     * @param  string|null $property_id Booking.com property (Hotel ID), when the listing is on several. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getListingRatePlanCatalog'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\RatePlanCatalogResponse|\Repull\Model\Error
     */
    public function getListingRatePlanCatalog(
        int $id,
        ?string $property_id = null,
        string $contentType = self::contentTypes['getListingRatePlanCatalog'][0]
    ): \Repull\Model\RatePlanCatalogResponse|\Repull\Model\Error
    {
        list($response) = $this->getListingRatePlanCatalogWithHttpInfo($id, $property_id, $contentType);
        return $response;
    }

    /**
     * Operation getListingRatePlanCatalogWithHttpInfo
     *
     * Rate plan catalog
     *
     * @param  int $id Listing ID (required)
     * @param  string|null $property_id Booking.com property (Hotel ID), when the listing is on several. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getListingRatePlanCatalog'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\RatePlanCatalogResponse|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function getListingRatePlanCatalogWithHttpInfo(
        int $id,
        ?string $property_id = null,
        string $contentType = self::contentTypes['getListingRatePlanCatalog'][0]
    ): array
    {
        $request = $this->getListingRatePlanCatalogRequest($id, $property_id, $contentType);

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
                        '\Repull\Model\RatePlanCatalogResponse',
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
                '\Repull\Model\RatePlanCatalogResponse',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\RatePlanCatalogResponse',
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
     * Operation getListingRatePlanCatalogAsync
     *
     * Rate plan catalog
     *
     * @param  int $id Listing ID (required)
     * @param  string|null $property_id Booking.com property (Hotel ID), when the listing is on several. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getListingRatePlanCatalog'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getListingRatePlanCatalogAsync(
        int $id,
        ?string $property_id = null,
        string $contentType = self::contentTypes['getListingRatePlanCatalog'][0]
    ): PromiseInterface
    {
        return $this->getListingRatePlanCatalogAsyncWithHttpInfo($id, $property_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation getListingRatePlanCatalogAsyncWithHttpInfo
     *
     * Rate plan catalog
     *
     * @param  int $id Listing ID (required)
     * @param  string|null $property_id Booking.com property (Hotel ID), when the listing is on several. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getListingRatePlanCatalog'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getListingRatePlanCatalogAsyncWithHttpInfo(
        int $id,
        ?string $property_id = null,
        string $contentType = self::contentTypes['getListingRatePlanCatalog'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\RatePlanCatalogResponse';
        $request = $this->getListingRatePlanCatalogRequest($id, $property_id, $contentType);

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
     * Create request for operation 'getListingRatePlanCatalog'
     *
     * @param  int $id Listing ID (required)
     * @param  string|null $property_id Booking.com property (Hotel ID), when the listing is on several. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getListingRatePlanCatalog'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function getListingRatePlanCatalogRequest(
        int $id,
        ?string $property_id = null,
        string $contentType = self::contentTypes['getListingRatePlanCatalog'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling getListingRatePlanCatalog'
            );
        }



        $resourcePath = '/v1/listings/{id}/rate-plans/catalog';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $property_id,
            'propertyId', // param base name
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
     * Operation listListingRatePlans
     *
     * List a listing&#39;s rate plans
     *
     * @param  int $id Listing ID (required)
     * @param  string|null $channel Only this channel&#39;s plans. Default: every channel the listing is on. (optional)
     * @param  string|null $status &#x60;active&#x60; (default), &#x60;inactive&#x60; (deactivated) or &#x60;all&#x60;. (optional, default to 'active')
     * @param  string|null $property_id Booking.com property (Hotel ID). Needed only when the listing has a room on several Booking.com properties. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listListingRatePlans'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\RatePlanListResponse|\Repull\Model\Error
     */
    public function listListingRatePlans(
        int $id,
        ?string $channel = null,
        ?string $status = 'active',
        ?string $property_id = null,
        string $contentType = self::contentTypes['listListingRatePlans'][0]
    ): \Repull\Model\RatePlanListResponse|\Repull\Model\Error
    {
        list($response) = $this->listListingRatePlansWithHttpInfo($id, $channel, $status, $property_id, $contentType);
        return $response;
    }

    /**
     * Operation listListingRatePlansWithHttpInfo
     *
     * List a listing&#39;s rate plans
     *
     * @param  int $id Listing ID (required)
     * @param  string|null $channel Only this channel&#39;s plans. Default: every channel the listing is on. (optional)
     * @param  string|null $status &#x60;active&#x60; (default), &#x60;inactive&#x60; (deactivated) or &#x60;all&#x60;. (optional, default to 'active')
     * @param  string|null $property_id Booking.com property (Hotel ID). Needed only when the listing has a room on several Booking.com properties. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listListingRatePlans'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\RatePlanListResponse|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function listListingRatePlansWithHttpInfo(
        int $id,
        ?string $channel = null,
        ?string $status = 'active',
        ?string $property_id = null,
        string $contentType = self::contentTypes['listListingRatePlans'][0]
    ): array
    {
        $request = $this->listListingRatePlansRequest($id, $channel, $status, $property_id, $contentType);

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
                        '\Repull\Model\RatePlanListResponse',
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
                '\Repull\Model\RatePlanListResponse',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\RatePlanListResponse',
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
     * Operation listListingRatePlansAsync
     *
     * List a listing&#39;s rate plans
     *
     * @param  int $id Listing ID (required)
     * @param  string|null $channel Only this channel&#39;s plans. Default: every channel the listing is on. (optional)
     * @param  string|null $status &#x60;active&#x60; (default), &#x60;inactive&#x60; (deactivated) or &#x60;all&#x60;. (optional, default to 'active')
     * @param  string|null $property_id Booking.com property (Hotel ID). Needed only when the listing has a room on several Booking.com properties. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listListingRatePlans'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function listListingRatePlansAsync(
        int $id,
        ?string $channel = null,
        ?string $status = 'active',
        ?string $property_id = null,
        string $contentType = self::contentTypes['listListingRatePlans'][0]
    ): PromiseInterface
    {
        return $this->listListingRatePlansAsyncWithHttpInfo($id, $channel, $status, $property_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation listListingRatePlansAsyncWithHttpInfo
     *
     * List a listing&#39;s rate plans
     *
     * @param  int $id Listing ID (required)
     * @param  string|null $channel Only this channel&#39;s plans. Default: every channel the listing is on. (optional)
     * @param  string|null $status &#x60;active&#x60; (default), &#x60;inactive&#x60; (deactivated) or &#x60;all&#x60;. (optional, default to 'active')
     * @param  string|null $property_id Booking.com property (Hotel ID). Needed only when the listing has a room on several Booking.com properties. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listListingRatePlans'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function listListingRatePlansAsyncWithHttpInfo(
        int $id,
        ?string $channel = null,
        ?string $status = 'active',
        ?string $property_id = null,
        string $contentType = self::contentTypes['listListingRatePlans'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\RatePlanListResponse';
        $request = $this->listListingRatePlansRequest($id, $channel, $status, $property_id, $contentType);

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
     * Create request for operation 'listListingRatePlans'
     *
     * @param  int $id Listing ID (required)
     * @param  string|null $channel Only this channel&#39;s plans. Default: every channel the listing is on. (optional)
     * @param  string|null $status &#x60;active&#x60; (default), &#x60;inactive&#x60; (deactivated) or &#x60;all&#x60;. (optional, default to 'active')
     * @param  string|null $property_id Booking.com property (Hotel ID). Needed only when the listing has a room on several Booking.com properties. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listListingRatePlans'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function listListingRatePlansRequest(
        int $id,
        ?string $channel = null,
        ?string $status = 'active',
        ?string $property_id = null,
        string $contentType = self::contentTypes['listListingRatePlans'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling listListingRatePlans'
            );
        }





        $resourcePath = '/v1/listings/{id}/rate-plans';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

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
            $status,
            'status', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $property_id,
            'propertyId', // param base name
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
     * Operation updateListingRatePlan
     *
     * Update a rate plan
     *
     * @param  int $id Listing ID (required)
     * @param  string $rate_plan_id The plan&#39;s &#x60;id&#x60;, e.g. &#x60;booking:30000003&#x60; or &#x60;expedia:123&#x60;. A bare number works when the listing is on only one of the two channels. (required)
     * @param  \Repull\Model\RatePlanUpdateRequest $rate_plan_update_request rate_plan_update_request (required)
     * @param  string|null $property_id Booking.com property (Hotel ID), when the listing is on several. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateListingRatePlan'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\RatePlanResponse|\Repull\Model\Error|null
     */
    public function updateListingRatePlan(
        int $id,
        string $rate_plan_id,
        \Repull\Model\RatePlanUpdateRequest $rate_plan_update_request,
        ?string $property_id = null,
        string $contentType = self::contentTypes['updateListingRatePlan'][0]
    ): \Repull\Model\RatePlanResponse|\Repull\Model\Error|null
    {
        list($response) = $this->updateListingRatePlanWithHttpInfo($id, $rate_plan_id, $rate_plan_update_request, $property_id, $contentType);
        return $response;
    }

    /**
     * Operation updateListingRatePlanWithHttpInfo
     *
     * Update a rate plan
     *
     * @param  int $id Listing ID (required)
     * @param  string $rate_plan_id The plan&#39;s &#x60;id&#x60;, e.g. &#x60;booking:30000003&#x60; or &#x60;expedia:123&#x60;. A bare number works when the listing is on only one of the two channels. (required)
     * @param  \Repull\Model\RatePlanUpdateRequest $rate_plan_update_request (required)
     * @param  string|null $property_id Booking.com property (Hotel ID), when the listing is on several. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateListingRatePlan'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\RatePlanResponse|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function updateListingRatePlanWithHttpInfo(
        int $id,
        string $rate_plan_id,
        \Repull\Model\RatePlanUpdateRequest $rate_plan_update_request,
        ?string $property_id = null,
        string $contentType = self::contentTypes['updateListingRatePlan'][0]
    ): array
    {
        $request = $this->updateListingRatePlanRequest($id, $rate_plan_id, $rate_plan_update_request, $property_id, $contentType);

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
                        '\Repull\Model\RatePlanResponse',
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
                '\Repull\Model\RatePlanResponse',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\RatePlanResponse',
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
     * Operation updateListingRatePlanAsync
     *
     * Update a rate plan
     *
     * @param  int $id Listing ID (required)
     * @param  string $rate_plan_id The plan&#39;s &#x60;id&#x60;, e.g. &#x60;booking:30000003&#x60; or &#x60;expedia:123&#x60;. A bare number works when the listing is on only one of the two channels. (required)
     * @param  \Repull\Model\RatePlanUpdateRequest $rate_plan_update_request (required)
     * @param  string|null $property_id Booking.com property (Hotel ID), when the listing is on several. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateListingRatePlan'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function updateListingRatePlanAsync(
        int $id,
        string $rate_plan_id,
        \Repull\Model\RatePlanUpdateRequest $rate_plan_update_request,
        ?string $property_id = null,
        string $contentType = self::contentTypes['updateListingRatePlan'][0]
    ): PromiseInterface
    {
        return $this->updateListingRatePlanAsyncWithHttpInfo($id, $rate_plan_id, $rate_plan_update_request, $property_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation updateListingRatePlanAsyncWithHttpInfo
     *
     * Update a rate plan
     *
     * @param  int $id Listing ID (required)
     * @param  string $rate_plan_id The plan&#39;s &#x60;id&#x60;, e.g. &#x60;booking:30000003&#x60; or &#x60;expedia:123&#x60;. A bare number works when the listing is on only one of the two channels. (required)
     * @param  \Repull\Model\RatePlanUpdateRequest $rate_plan_update_request (required)
     * @param  string|null $property_id Booking.com property (Hotel ID), when the listing is on several. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateListingRatePlan'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function updateListingRatePlanAsyncWithHttpInfo(
        int $id,
        string $rate_plan_id,
        \Repull\Model\RatePlanUpdateRequest $rate_plan_update_request,
        ?string $property_id = null,
        string $contentType = self::contentTypes['updateListingRatePlan'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\RatePlanResponse';
        $request = $this->updateListingRatePlanRequest($id, $rate_plan_id, $rate_plan_update_request, $property_id, $contentType);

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
     * Create request for operation 'updateListingRatePlan'
     *
     * @param  int $id Listing ID (required)
     * @param  string $rate_plan_id The plan&#39;s &#x60;id&#x60;, e.g. &#x60;booking:30000003&#x60; or &#x60;expedia:123&#x60;. A bare number works when the listing is on only one of the two channels. (required)
     * @param  \Repull\Model\RatePlanUpdateRequest $rate_plan_update_request (required)
     * @param  string|null $property_id Booking.com property (Hotel ID), when the listing is on several. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateListingRatePlan'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function updateListingRatePlanRequest(
        int $id,
        string $rate_plan_id,
        \Repull\Model\RatePlanUpdateRequest $rate_plan_update_request,
        ?string $property_id = null,
        string $contentType = self::contentTypes['updateListingRatePlan'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling updateListingRatePlan'
            );
        }

        // verify the required parameter 'rate_plan_id' is set
        if ($rate_plan_id === null || (is_array($rate_plan_id) && count($rate_plan_id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $rate_plan_id when calling updateListingRatePlan'
            );
        }

        // verify the required parameter 'rate_plan_update_request' is set
        if ($rate_plan_update_request === null || (is_array($rate_plan_update_request) && count($rate_plan_update_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $rate_plan_update_request when calling updateListingRatePlan'
            );
        }



        $resourcePath = '/v1/listings/{id}/rate-plans/{ratePlanId}';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $property_id,
            'propertyId', // param base name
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
        // path params
        if ($rate_plan_id !== null) {
            $resourcePath = str_replace(
                '{ratePlanId}',
                ObjectSerializer::toPathValue($rate_plan_id),
                $resourcePath
            );
        }


        $headers = $this->headerSelector->selectHeaders(
            ['application/json', ],
            $contentType,
            $multipart
        );

        // for model (json/xml)
        if (isset($rate_plan_update_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($rate_plan_update_request));
            } else {
                $httpBody = $rate_plan_update_request;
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
