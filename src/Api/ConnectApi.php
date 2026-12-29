<?php
/**
 * ConnectApi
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
 * ConnectApi Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 */
class ConnectApi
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
        'bookingConnectCallback' => [
            'application/json',
        ],
        'createConnectSession' => [
            'application/json',
        ],
        'createConnection' => [
            'application/json',
        ],
        'createPriceLabsKey' => [
            'application/json',
        ],
        'deleteConnection' => [
            'application/json',
        ],
        'getBookingExtranetLoginConfig' => [
            'application/json',
        ],
        'getBookingExtranetLoginStatus' => [
            'application/json',
        ],
        'getConnectStatus' => [
            'application/json',
        ],
        'getConnectWritePolicy' => [
            'application/json',
        ],
        'getExpediaLoginStatus' => [
            'application/json',
        ],
        'getPriceLabsSessionStatus' => [
            'application/json',
        ],
        'getVrboConnectImport' => [
            'application/json',
        ],
        'inviteBookingExtranetUser' => [
            'application/json',
        ],
        'listConnectBookingRooms' => [
            'application/json',
        ],
        'listConnectProviders' => [
            'application/json',
        ],
        'listConnections' => [
            'application/json',
        ],
        'listTiketConnectRooms' => [
            'application/json',
        ],
        'mapConnectBookingRooms' => [
            'application/json',
        ],
        'mapTiketConnectRooms' => [
            'application/json',
        ],
        'recheckBookingExtranetLogin' => [
            'application/json',
        ],
        'rentalReadyConnectCallback' => [
            'application/json',
        ],
        'resumeConnect' => [
            'application/json',
        ],
        'searchConnectSessionListingOptions' => [
            'application/json',
        ],
        'selectConnectProvider' => [
            'application/json',
        ],
        'startBookingExtranetLogin' => [
            'application/json',
        ],
        'startExpediaLogin' => [
            'application/json',
        ],
        'submitBeds24Credentials' => [
            'application/json',
        ],
        'submitBookingsyncCredentials' => [
            'application/json',
        ],
        'submitCiirusCredentials' => [
            'application/json',
        ],
        'submitCloudbedsCredentials' => [
            'application/json',
        ],
        'submitExpediaLoginCode' => [
            'application/json',
        ],
        'submitGuestyCredentials' => [
            'application/json',
        ],
        'submitHospitableCredentials' => [
            'application/json',
        ],
        'submitHostawayCredentials' => [
            'application/json',
        ],
        'submitIgmsCredentials' => [
            'application/json',
        ],
        'submitLodgifyCredentials' => [
            'application/json',
        ],
        'submitMewsCredentials' => [
            'application/json',
        ],
        'submitOwnerrezCredentials' => [
            'application/json',
        ],
        'submitSmoobuCredentials' => [
            'application/json',
        ],
        'submitStreamlineCredentials' => [
            'application/json',
        ],
        'submitTrackCredentials' => [
            'application/json',
        ],
        'submitVrboCredentials' => [
            'application/json',
        ],
        'tokeetConnectCallback' => [
            'application/json',
        ],
        'updateConnectWritePolicy' => [
            'application/json',
        ],
        'verifyBookingHotel' => [
            'application/json',
        ],
        'verifyTiketClaim' => [
            'application/json',
        ],
        'vrboLogin' => [
            'application/json',
        ],
        'zeevouConnectCallback' => [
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
     * Operation bookingConnectCallback
     *
     * Booking.com connectivity callback
     *
     * @param  array<string,mixed> $request_body request_body (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['bookingConnectCallback'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\Error|null
     */
    public function bookingConnectCallback(
        array $request_body,
        string $contentType = self::contentTypes['bookingConnectCallback'][0]
    ): ?\Repull\Model\Error
    {
        list($response) = $this->bookingConnectCallbackWithHttpInfo($request_body, $contentType);
        return $response;
    }

    /**
     * Operation bookingConnectCallbackWithHttpInfo
     *
     * Booking.com connectivity callback
     *
     * @param  array<string,mixed> $request_body (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['bookingConnectCallback'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of null, HTTP status code, HTTP response headers (array of strings)
     */
    public function bookingConnectCallbackWithHttpInfo(
        array $request_body,
        string $contentType = self::contentTypes['bookingConnectCallback'][0]
    ): array
    {
        $request = $this->bookingConnectCallbackRequest($request_body, $contentType);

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


            return [null, $statusCode, $response->getHeaders()];
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 400:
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
     * Operation bookingConnectCallbackAsync
     *
     * Booking.com connectivity callback
     *
     * @param  array<string,mixed> $request_body (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['bookingConnectCallback'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function bookingConnectCallbackAsync(
        array $request_body,
        string $contentType = self::contentTypes['bookingConnectCallback'][0]
    ): PromiseInterface
    {
        return $this->bookingConnectCallbackAsyncWithHttpInfo($request_body, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation bookingConnectCallbackAsyncWithHttpInfo
     *
     * Booking.com connectivity callback
     *
     * @param  array<string,mixed> $request_body (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['bookingConnectCallback'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function bookingConnectCallbackAsyncWithHttpInfo(
        array $request_body,
        string $contentType = self::contentTypes['bookingConnectCallback'][0]
    ): PromiseInterface
    {
        $returnType = '';
        $request = $this->bookingConnectCallbackRequest($request_body, $contentType);

        return $this->client
            ->sendAsync($request, $this->createHttpClientOption())
            ->then(
                function ($response) use ($returnType) {
                    return [null, $response->getStatusCode(), $response->getHeaders()];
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
     * Create request for operation 'bookingConnectCallback'
     *
     * @param  array<string,mixed> $request_body (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['bookingConnectCallback'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function bookingConnectCallbackRequest(
        array $request_body,
        string $contentType = self::contentTypes['bookingConnectCallback'][0]
    ): Request
    {

        // verify the required parameter 'request_body' is set
        if ($request_body === null || (is_array($request_body) && count($request_body) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $request_body when calling bookingConnectCallback'
            );
        }


        $resourcePath = '/v1/connect/booking/callback';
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
        if (isset($request_body)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($request_body));
            } else {
                $httpBody = $request_body;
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
     * Operation createConnectSession
     *
     * Create a multi-channel Connect picker session
     *
     * @param  \Repull\Model\CreateConnectSessionRequest $create_connect_session_request create_connect_session_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['createConnectSession'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\ConnectSession
     */
    public function createConnectSession(
        \Repull\Model\CreateConnectSessionRequest $create_connect_session_request,
        string $contentType = self::contentTypes['createConnectSession'][0]
    ): \Repull\Model\ConnectSession
    {
        list($response) = $this->createConnectSessionWithHttpInfo($create_connect_session_request, $contentType);
        return $response;
    }

    /**
     * Operation createConnectSessionWithHttpInfo
     *
     * Create a multi-channel Connect picker session
     *
     * @param  \Repull\Model\CreateConnectSessionRequest $create_connect_session_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['createConnectSession'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\ConnectSession, HTTP status code, HTTP response headers (array of strings)
     */
    public function createConnectSessionWithHttpInfo(
        \Repull\Model\CreateConnectSessionRequest $create_connect_session_request,
        string $contentType = self::contentTypes['createConnectSession'][0]
    ): array
    {
        $request = $this->createConnectSessionRequest($create_connect_session_request, $contentType);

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
                        '\Repull\Model\ConnectSession',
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
                '\Repull\Model\ConnectSession',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 201:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\ConnectSession',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation createConnectSessionAsync
     *
     * Create a multi-channel Connect picker session
     *
     * @param  \Repull\Model\CreateConnectSessionRequest $create_connect_session_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['createConnectSession'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function createConnectSessionAsync(
        \Repull\Model\CreateConnectSessionRequest $create_connect_session_request,
        string $contentType = self::contentTypes['createConnectSession'][0]
    ): PromiseInterface
    {
        return $this->createConnectSessionAsyncWithHttpInfo($create_connect_session_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation createConnectSessionAsyncWithHttpInfo
     *
     * Create a multi-channel Connect picker session
     *
     * @param  \Repull\Model\CreateConnectSessionRequest $create_connect_session_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['createConnectSession'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function createConnectSessionAsyncWithHttpInfo(
        \Repull\Model\CreateConnectSessionRequest $create_connect_session_request,
        string $contentType = self::contentTypes['createConnectSession'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\ConnectSession';
        $request = $this->createConnectSessionRequest($create_connect_session_request, $contentType);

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
     * Create request for operation 'createConnectSession'
     *
     * @param  \Repull\Model\CreateConnectSessionRequest $create_connect_session_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['createConnectSession'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function createConnectSessionRequest(
        \Repull\Model\CreateConnectSessionRequest $create_connect_session_request,
        string $contentType = self::contentTypes['createConnectSession'][0]
    ): Request
    {

        // verify the required parameter 'create_connect_session_request' is set
        if ($create_connect_session_request === null || (is_array($create_connect_session_request) && count($create_connect_session_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $create_connect_session_request when calling createConnectSession'
            );
        }


        $resourcePath = '/v1/connect';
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
        if (isset($create_connect_session_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($create_connect_session_request));
            } else {
                $httpBody = $create_connect_session_request;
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
     * Operation createConnection
     *
     * Connect to PMS/OTA provider
     *
     * @param  string $provider PMS provider slug (e.g., hostaway, guesty, ownerrez) (required)
     * @param  \Repull\Model\CreateConnectionRequest|null $create_connection_request create_connection_request (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['createConnection'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\ConnectProviderSession
     */
    public function createConnection(
        string $provider,
        ?\Repull\Model\CreateConnectionRequest $create_connection_request = null,
        string $contentType = self::contentTypes['createConnection'][0]
    ): \Repull\Model\ConnectProviderSession
    {
        list($response) = $this->createConnectionWithHttpInfo($provider, $create_connection_request, $contentType);
        return $response;
    }

    /**
     * Operation createConnectionWithHttpInfo
     *
     * Connect to PMS/OTA provider
     *
     * @param  string $provider PMS provider slug (e.g., hostaway, guesty, ownerrez) (required)
     * @param  \Repull\Model\CreateConnectionRequest|null $create_connection_request (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['createConnection'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\ConnectProviderSession, HTTP status code, HTTP response headers (array of strings)
     */
    public function createConnectionWithHttpInfo(
        string $provider,
        ?\Repull\Model\CreateConnectionRequest $create_connection_request = null,
        string $contentType = self::contentTypes['createConnection'][0]
    ): array
    {
        $request = $this->createConnectionRequest($provider, $create_connection_request, $contentType);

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
                        '\Repull\Model\ConnectProviderSession',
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
                '\Repull\Model\ConnectProviderSession',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\ConnectProviderSession',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation createConnectionAsync
     *
     * Connect to PMS/OTA provider
     *
     * @param  string $provider PMS provider slug (e.g., hostaway, guesty, ownerrez) (required)
     * @param  \Repull\Model\CreateConnectionRequest|null $create_connection_request (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['createConnection'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function createConnectionAsync(
        string $provider,
        ?\Repull\Model\CreateConnectionRequest $create_connection_request = null,
        string $contentType = self::contentTypes['createConnection'][0]
    ): PromiseInterface
    {
        return $this->createConnectionAsyncWithHttpInfo($provider, $create_connection_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation createConnectionAsyncWithHttpInfo
     *
     * Connect to PMS/OTA provider
     *
     * @param  string $provider PMS provider slug (e.g., hostaway, guesty, ownerrez) (required)
     * @param  \Repull\Model\CreateConnectionRequest|null $create_connection_request (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['createConnection'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function createConnectionAsyncWithHttpInfo(
        string $provider,
        ?\Repull\Model\CreateConnectionRequest $create_connection_request = null,
        string $contentType = self::contentTypes['createConnection'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\ConnectProviderSession';
        $request = $this->createConnectionRequest($provider, $create_connection_request, $contentType);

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
     * Create request for operation 'createConnection'
     *
     * @param  string $provider PMS provider slug (e.g., hostaway, guesty, ownerrez) (required)
     * @param  \Repull\Model\CreateConnectionRequest|null $create_connection_request (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['createConnection'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function createConnectionRequest(
        string $provider,
        ?\Repull\Model\CreateConnectionRequest $create_connection_request = null,
        string $contentType = self::contentTypes['createConnection'][0]
    ): Request
    {

        // verify the required parameter 'provider' is set
        if ($provider === null || (is_array($provider) && count($provider) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $provider when calling createConnection'
            );
        }



        $resourcePath = '/v1/connect/{provider}';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;



        // path params
        if ($provider !== null) {
            $resourcePath = str_replace(
                '{provider}',
                ObjectSerializer::toPathValue($provider),
                $resourcePath
            );
        }


        $headers = $this->headerSelector->selectHeaders(
            ['application/json', ],
            $contentType,
            $multipart
        );

        // for model (json/xml)
        if (isset($create_connection_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($create_connection_request));
            } else {
                $httpBody = $create_connection_request;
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
     * Operation createPriceLabsKey
     *
     * Create a PriceLabs key (headless)
     *
     * @param  \Repull\Model\CreatePriceLabsKeyRequest|null $create_price_labs_key_request create_price_labs_key_request (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['createPriceLabsKey'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\CreatePriceLabsKey201Response|\Repull\Model\Error
     */
    public function createPriceLabsKey(
        ?\Repull\Model\CreatePriceLabsKeyRequest $create_price_labs_key_request = null,
        string $contentType = self::contentTypes['createPriceLabsKey'][0]
    ): \Repull\Model\CreatePriceLabsKey201Response|\Repull\Model\Error
    {
        list($response) = $this->createPriceLabsKeyWithHttpInfo($create_price_labs_key_request, $contentType);
        return $response;
    }

    /**
     * Operation createPriceLabsKeyWithHttpInfo
     *
     * Create a PriceLabs key (headless)
     *
     * @param  \Repull\Model\CreatePriceLabsKeyRequest|null $create_price_labs_key_request (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['createPriceLabsKey'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\CreatePriceLabsKey201Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function createPriceLabsKeyWithHttpInfo(
        ?\Repull\Model\CreatePriceLabsKeyRequest $create_price_labs_key_request = null,
        string $contentType = self::contentTypes['createPriceLabsKey'][0]
    ): array
    {
        $request = $this->createPriceLabsKeyRequest($create_price_labs_key_request, $contentType);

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
                        '\Repull\Model\CreatePriceLabsKey201Response',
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
                case 500:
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
                '\Repull\Model\CreatePriceLabsKey201Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 201:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\CreatePriceLabsKey201Response',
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
                case 500:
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
     * Operation createPriceLabsKeyAsync
     *
     * Create a PriceLabs key (headless)
     *
     * @param  \Repull\Model\CreatePriceLabsKeyRequest|null $create_price_labs_key_request (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['createPriceLabsKey'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function createPriceLabsKeyAsync(
        ?\Repull\Model\CreatePriceLabsKeyRequest $create_price_labs_key_request = null,
        string $contentType = self::contentTypes['createPriceLabsKey'][0]
    ): PromiseInterface
    {
        return $this->createPriceLabsKeyAsyncWithHttpInfo($create_price_labs_key_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation createPriceLabsKeyAsyncWithHttpInfo
     *
     * Create a PriceLabs key (headless)
     *
     * @param  \Repull\Model\CreatePriceLabsKeyRequest|null $create_price_labs_key_request (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['createPriceLabsKey'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function createPriceLabsKeyAsyncWithHttpInfo(
        ?\Repull\Model\CreatePriceLabsKeyRequest $create_price_labs_key_request = null,
        string $contentType = self::contentTypes['createPriceLabsKey'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\CreatePriceLabsKey201Response';
        $request = $this->createPriceLabsKeyRequest($create_price_labs_key_request, $contentType);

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
     * Create request for operation 'createPriceLabsKey'
     *
     * @param  \Repull\Model\CreatePriceLabsKeyRequest|null $create_price_labs_key_request (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['createPriceLabsKey'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function createPriceLabsKeyRequest(
        ?\Repull\Model\CreatePriceLabsKeyRequest $create_price_labs_key_request = null,
        string $contentType = self::contentTypes['createPriceLabsKey'][0]
    ): Request
    {



        $resourcePath = '/v1/connect/pricelabs/key';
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
        if (isset($create_price_labs_key_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($create_price_labs_key_request));
            } else {
                $httpBody = $create_price_labs_key_request;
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
     * Operation deleteConnection
     *
     * Disconnect provider
     *
     * @param  string $provider PMS provider slug (e.g., hostaway, guesty, ownerrez) (required)
     * @param  string|null $account_id The account to disconnect: the Airbnb host id (&#x60;accounts[].externalAccountId&#x60; on &#x60;GET /v1/connect/airbnb&#x60;), the Booking.com hotel id, or for &#x60;booking-extranet-login&#x60; and &#x60;vrbo-login&#x60; the platform&#39;s account id (&#x60;accounts[].externalAccountId&#x60; on &#x60;GET /v1/connect/{provider}&#x60;). Required when the workspace has more than one connected account for the provider. Not the same as the &#x60;X-Account-Id&#x60; header. (optional)
     * @param  string|null $id PriceLabs only: the connection to revoke (&#x60;accounts[].id&#x60; on &#x60;GET /v1/connect/pricelabs&#x60;). Required when the workspace has more than one. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['deleteConnection'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\DeleteConnection200Response|\Repull\Model\Error
     */
    public function deleteConnection(
        string $provider,
        ?string $account_id = null,
        ?string $id = null,
        string $contentType = self::contentTypes['deleteConnection'][0]
    ): \Repull\Model\DeleteConnection200Response|\Repull\Model\Error
    {
        list($response) = $this->deleteConnectionWithHttpInfo($provider, $account_id, $id, $contentType);
        return $response;
    }

    /**
     * Operation deleteConnectionWithHttpInfo
     *
     * Disconnect provider
     *
     * @param  string $provider PMS provider slug (e.g., hostaway, guesty, ownerrez) (required)
     * @param  string|null $account_id The account to disconnect: the Airbnb host id (&#x60;accounts[].externalAccountId&#x60; on &#x60;GET /v1/connect/airbnb&#x60;), the Booking.com hotel id, or for &#x60;booking-extranet-login&#x60; and &#x60;vrbo-login&#x60; the platform&#39;s account id (&#x60;accounts[].externalAccountId&#x60; on &#x60;GET /v1/connect/{provider}&#x60;). Required when the workspace has more than one connected account for the provider. Not the same as the &#x60;X-Account-Id&#x60; header. (optional)
     * @param  string|null $id PriceLabs only: the connection to revoke (&#x60;accounts[].id&#x60; on &#x60;GET /v1/connect/pricelabs&#x60;). Required when the workspace has more than one. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['deleteConnection'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\DeleteConnection200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function deleteConnectionWithHttpInfo(
        string $provider,
        ?string $account_id = null,
        ?string $id = null,
        string $contentType = self::contentTypes['deleteConnection'][0]
    ): array
    {
        $request = $this->deleteConnectionRequest($provider, $account_id, $id, $contentType);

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
                        '\Repull\Model\DeleteConnection200Response',
                        $request,
                        $response,
                    );
                case 401:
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
                case 501:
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
                '\Repull\Model\DeleteConnection200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\DeleteConnection200Response',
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
                case 501:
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
     * Operation deleteConnectionAsync
     *
     * Disconnect provider
     *
     * @param  string $provider PMS provider slug (e.g., hostaway, guesty, ownerrez) (required)
     * @param  string|null $account_id The account to disconnect: the Airbnb host id (&#x60;accounts[].externalAccountId&#x60; on &#x60;GET /v1/connect/airbnb&#x60;), the Booking.com hotel id, or for &#x60;booking-extranet-login&#x60; and &#x60;vrbo-login&#x60; the platform&#39;s account id (&#x60;accounts[].externalAccountId&#x60; on &#x60;GET /v1/connect/{provider}&#x60;). Required when the workspace has more than one connected account for the provider. Not the same as the &#x60;X-Account-Id&#x60; header. (optional)
     * @param  string|null $id PriceLabs only: the connection to revoke (&#x60;accounts[].id&#x60; on &#x60;GET /v1/connect/pricelabs&#x60;). Required when the workspace has more than one. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['deleteConnection'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function deleteConnectionAsync(
        string $provider,
        ?string $account_id = null,
        ?string $id = null,
        string $contentType = self::contentTypes['deleteConnection'][0]
    ): PromiseInterface
    {
        return $this->deleteConnectionAsyncWithHttpInfo($provider, $account_id, $id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation deleteConnectionAsyncWithHttpInfo
     *
     * Disconnect provider
     *
     * @param  string $provider PMS provider slug (e.g., hostaway, guesty, ownerrez) (required)
     * @param  string|null $account_id The account to disconnect: the Airbnb host id (&#x60;accounts[].externalAccountId&#x60; on &#x60;GET /v1/connect/airbnb&#x60;), the Booking.com hotel id, or for &#x60;booking-extranet-login&#x60; and &#x60;vrbo-login&#x60; the platform&#39;s account id (&#x60;accounts[].externalAccountId&#x60; on &#x60;GET /v1/connect/{provider}&#x60;). Required when the workspace has more than one connected account for the provider. Not the same as the &#x60;X-Account-Id&#x60; header. (optional)
     * @param  string|null $id PriceLabs only: the connection to revoke (&#x60;accounts[].id&#x60; on &#x60;GET /v1/connect/pricelabs&#x60;). Required when the workspace has more than one. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['deleteConnection'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function deleteConnectionAsyncWithHttpInfo(
        string $provider,
        ?string $account_id = null,
        ?string $id = null,
        string $contentType = self::contentTypes['deleteConnection'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\DeleteConnection200Response';
        $request = $this->deleteConnectionRequest($provider, $account_id, $id, $contentType);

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
     * Create request for operation 'deleteConnection'
     *
     * @param  string $provider PMS provider slug (e.g., hostaway, guesty, ownerrez) (required)
     * @param  string|null $account_id The account to disconnect: the Airbnb host id (&#x60;accounts[].externalAccountId&#x60; on &#x60;GET /v1/connect/airbnb&#x60;), the Booking.com hotel id, or for &#x60;booking-extranet-login&#x60; and &#x60;vrbo-login&#x60; the platform&#39;s account id (&#x60;accounts[].externalAccountId&#x60; on &#x60;GET /v1/connect/{provider}&#x60;). Required when the workspace has more than one connected account for the provider. Not the same as the &#x60;X-Account-Id&#x60; header. (optional)
     * @param  string|null $id PriceLabs only: the connection to revoke (&#x60;accounts[].id&#x60; on &#x60;GET /v1/connect/pricelabs&#x60;). Required when the workspace has more than one. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['deleteConnection'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function deleteConnectionRequest(
        string $provider,
        ?string $account_id = null,
        ?string $id = null,
        string $contentType = self::contentTypes['deleteConnection'][0]
    ): Request
    {

        // verify the required parameter 'provider' is set
        if ($provider === null || (is_array($provider) && count($provider) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $provider when calling deleteConnection'
            );
        }




        $resourcePath = '/v1/connect/{provider}';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $account_id,
            'accountId', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $id,
            'id', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);


        // path params
        if ($provider !== null) {
            $resourcePath = str_replace(
                '{provider}',
                ObjectSerializer::toPathValue($provider),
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
     * Operation getBookingExtranetLoginConfig
     *
     * Booking.com direct-login config
     *
     * @param  string $session_id The Connect session ID (capability token). (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingExtranetLoginConfig'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\GetBookingExtranetLoginConfig200Response
     */
    public function getBookingExtranetLoginConfig(
        string $session_id,
        string $contentType = self::contentTypes['getBookingExtranetLoginConfig'][0]
    ): \Repull\Model\GetBookingExtranetLoginConfig200Response
    {
        list($response) = $this->getBookingExtranetLoginConfigWithHttpInfo($session_id, $contentType);
        return $response;
    }

    /**
     * Operation getBookingExtranetLoginConfigWithHttpInfo
     *
     * Booking.com direct-login config
     *
     * @param  string $session_id The Connect session ID (capability token). (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingExtranetLoginConfig'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\GetBookingExtranetLoginConfig200Response, HTTP status code, HTTP response headers (array of strings)
     */
    public function getBookingExtranetLoginConfigWithHttpInfo(
        string $session_id,
        string $contentType = self::contentTypes['getBookingExtranetLoginConfig'][0]
    ): array
    {
        $request = $this->getBookingExtranetLoginConfigRequest($session_id, $contentType);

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
                        '\Repull\Model\GetBookingExtranetLoginConfig200Response',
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
                '\Repull\Model\GetBookingExtranetLoginConfig200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\GetBookingExtranetLoginConfig200Response',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation getBookingExtranetLoginConfigAsync
     *
     * Booking.com direct-login config
     *
     * @param  string $session_id The Connect session ID (capability token). (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingExtranetLoginConfig'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getBookingExtranetLoginConfigAsync(
        string $session_id,
        string $contentType = self::contentTypes['getBookingExtranetLoginConfig'][0]
    ): PromiseInterface
    {
        return $this->getBookingExtranetLoginConfigAsyncWithHttpInfo($session_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation getBookingExtranetLoginConfigAsyncWithHttpInfo
     *
     * Booking.com direct-login config
     *
     * @param  string $session_id The Connect session ID (capability token). (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingExtranetLoginConfig'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getBookingExtranetLoginConfigAsyncWithHttpInfo(
        string $session_id,
        string $contentType = self::contentTypes['getBookingExtranetLoginConfig'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\GetBookingExtranetLoginConfig200Response';
        $request = $this->getBookingExtranetLoginConfigRequest($session_id, $contentType);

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
     * Create request for operation 'getBookingExtranetLoginConfig'
     *
     * @param  string $session_id The Connect session ID (capability token). (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingExtranetLoginConfig'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function getBookingExtranetLoginConfigRequest(
        string $session_id,
        string $contentType = self::contentTypes['getBookingExtranetLoginConfig'][0]
    ): Request
    {

        // verify the required parameter 'session_id' is set
        if ($session_id === null || (is_array($session_id) && count($session_id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $session_id when calling getBookingExtranetLoginConfig'
            );
        }


        $resourcePath = '/v1/connect/booking-extranet-login/session';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $session_id,
            'sessionId', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            true, // required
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
     * Operation getBookingExtranetLoginStatus
     *
     * Booking.com direct-login status
     *
     * @param  string $session_id The Connect session ID (capability token). (required)
     * @param  int $account_id account_id (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingExtranetLoginStatus'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\GetBookingExtranetLoginStatus200Response
     */
    public function getBookingExtranetLoginStatus(
        string $session_id,
        int $account_id,
        string $contentType = self::contentTypes['getBookingExtranetLoginStatus'][0]
    ): \Repull\Model\GetBookingExtranetLoginStatus200Response
    {
        list($response) = $this->getBookingExtranetLoginStatusWithHttpInfo($session_id, $account_id, $contentType);
        return $response;
    }

    /**
     * Operation getBookingExtranetLoginStatusWithHttpInfo
     *
     * Booking.com direct-login status
     *
     * @param  string $session_id The Connect session ID (capability token). (required)
     * @param  int $account_id (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingExtranetLoginStatus'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\GetBookingExtranetLoginStatus200Response, HTTP status code, HTTP response headers (array of strings)
     */
    public function getBookingExtranetLoginStatusWithHttpInfo(
        string $session_id,
        int $account_id,
        string $contentType = self::contentTypes['getBookingExtranetLoginStatus'][0]
    ): array
    {
        $request = $this->getBookingExtranetLoginStatusRequest($session_id, $account_id, $contentType);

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
                        '\Repull\Model\GetBookingExtranetLoginStatus200Response',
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
                '\Repull\Model\GetBookingExtranetLoginStatus200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\GetBookingExtranetLoginStatus200Response',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation getBookingExtranetLoginStatusAsync
     *
     * Booking.com direct-login status
     *
     * @param  string $session_id The Connect session ID (capability token). (required)
     * @param  int $account_id (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingExtranetLoginStatus'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getBookingExtranetLoginStatusAsync(
        string $session_id,
        int $account_id,
        string $contentType = self::contentTypes['getBookingExtranetLoginStatus'][0]
    ): PromiseInterface
    {
        return $this->getBookingExtranetLoginStatusAsyncWithHttpInfo($session_id, $account_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation getBookingExtranetLoginStatusAsyncWithHttpInfo
     *
     * Booking.com direct-login status
     *
     * @param  string $session_id The Connect session ID (capability token). (required)
     * @param  int $account_id (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingExtranetLoginStatus'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getBookingExtranetLoginStatusAsyncWithHttpInfo(
        string $session_id,
        int $account_id,
        string $contentType = self::contentTypes['getBookingExtranetLoginStatus'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\GetBookingExtranetLoginStatus200Response';
        $request = $this->getBookingExtranetLoginStatusRequest($session_id, $account_id, $contentType);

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
     * Create request for operation 'getBookingExtranetLoginStatus'
     *
     * @param  string $session_id The Connect session ID (capability token). (required)
     * @param  int $account_id (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingExtranetLoginStatus'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function getBookingExtranetLoginStatusRequest(
        string $session_id,
        int $account_id,
        string $contentType = self::contentTypes['getBookingExtranetLoginStatus'][0]
    ): Request
    {

        // verify the required parameter 'session_id' is set
        if ($session_id === null || (is_array($session_id) && count($session_id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $session_id when calling getBookingExtranetLoginStatus'
            );
        }

        // verify the required parameter 'account_id' is set
        if ($account_id === null || (is_array($account_id) && count($account_id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $account_id when calling getBookingExtranetLoginStatus'
            );
        }


        $resourcePath = '/v1/connect/booking-extranet-login/status';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $session_id,
            'sessionId', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            true, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $account_id,
            'accountId', // param base name
            'integer', // openApiType
            'form', // style
            true, // explode
            true, // required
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
     * Operation getConnectStatus
     *
     * Get connection status
     *
     * @param  string $provider PMS provider slug (e.g., hostaway, guesty, ownerrez) (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getConnectStatus'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\ConnectStatus
     */
    public function getConnectStatus(
        string $provider,
        string $contentType = self::contentTypes['getConnectStatus'][0]
    ): \Repull\Model\ConnectStatus
    {
        list($response) = $this->getConnectStatusWithHttpInfo($provider, $contentType);
        return $response;
    }

    /**
     * Operation getConnectStatusWithHttpInfo
     *
     * Get connection status
     *
     * @param  string $provider PMS provider slug (e.g., hostaway, guesty, ownerrez) (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getConnectStatus'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\ConnectStatus, HTTP status code, HTTP response headers (array of strings)
     */
    public function getConnectStatusWithHttpInfo(
        string $provider,
        string $contentType = self::contentTypes['getConnectStatus'][0]
    ): array
    {
        $request = $this->getConnectStatusRequest($provider, $contentType);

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
                        '\Repull\Model\ConnectStatus',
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
                '\Repull\Model\ConnectStatus',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\ConnectStatus',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation getConnectStatusAsync
     *
     * Get connection status
     *
     * @param  string $provider PMS provider slug (e.g., hostaway, guesty, ownerrez) (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getConnectStatus'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getConnectStatusAsync(
        string $provider,
        string $contentType = self::contentTypes['getConnectStatus'][0]
    ): PromiseInterface
    {
        return $this->getConnectStatusAsyncWithHttpInfo($provider, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation getConnectStatusAsyncWithHttpInfo
     *
     * Get connection status
     *
     * @param  string $provider PMS provider slug (e.g., hostaway, guesty, ownerrez) (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getConnectStatus'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getConnectStatusAsyncWithHttpInfo(
        string $provider,
        string $contentType = self::contentTypes['getConnectStatus'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\ConnectStatus';
        $request = $this->getConnectStatusRequest($provider, $contentType);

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
     * Create request for operation 'getConnectStatus'
     *
     * @param  string $provider PMS provider slug (e.g., hostaway, guesty, ownerrez) (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getConnectStatus'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function getConnectStatusRequest(
        string $provider,
        string $contentType = self::contentTypes['getConnectStatus'][0]
    ): Request
    {

        // verify the required parameter 'provider' is set
        if ($provider === null || (is_array($provider) && count($provider) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $provider when calling getConnectStatus'
            );
        }


        $resourcePath = '/v1/connect/{provider}';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;



        // path params
        if ($provider !== null) {
            $resourcePath = str_replace(
                '{provider}',
                ObjectSerializer::toPathValue($provider),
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
     * Operation getConnectWritePolicy
     *
     * Get what the app may change in a PMS
     *
     * @param  string $provider PMS provider slug (e.g., hostaway, guesty, ownerrez) (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getConnectWritePolicy'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\GetConnectWritePolicy200Response|\Repull\Model\Error
     */
    public function getConnectWritePolicy(
        string $provider,
        string $contentType = self::contentTypes['getConnectWritePolicy'][0]
    ): \Repull\Model\GetConnectWritePolicy200Response|\Repull\Model\Error
    {
        list($response) = $this->getConnectWritePolicyWithHttpInfo($provider, $contentType);
        return $response;
    }

    /**
     * Operation getConnectWritePolicyWithHttpInfo
     *
     * Get what the app may change in a PMS
     *
     * @param  string $provider PMS provider slug (e.g., hostaway, guesty, ownerrez) (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getConnectWritePolicy'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\GetConnectWritePolicy200Response|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function getConnectWritePolicyWithHttpInfo(
        string $provider,
        string $contentType = self::contentTypes['getConnectWritePolicy'][0]
    ): array
    {
        $request = $this->getConnectWritePolicyRequest($provider, $contentType);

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
                        '\Repull\Model\GetConnectWritePolicy200Response',
                        $request,
                        $response,
                    );
                case 400:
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
                '\Repull\Model\GetConnectWritePolicy200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\GetConnectWritePolicy200Response',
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
     * Operation getConnectWritePolicyAsync
     *
     * Get what the app may change in a PMS
     *
     * @param  string $provider PMS provider slug (e.g., hostaway, guesty, ownerrez) (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getConnectWritePolicy'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getConnectWritePolicyAsync(
        string $provider,
        string $contentType = self::contentTypes['getConnectWritePolicy'][0]
    ): PromiseInterface
    {
        return $this->getConnectWritePolicyAsyncWithHttpInfo($provider, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation getConnectWritePolicyAsyncWithHttpInfo
     *
     * Get what the app may change in a PMS
     *
     * @param  string $provider PMS provider slug (e.g., hostaway, guesty, ownerrez) (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getConnectWritePolicy'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getConnectWritePolicyAsyncWithHttpInfo(
        string $provider,
        string $contentType = self::contentTypes['getConnectWritePolicy'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\GetConnectWritePolicy200Response';
        $request = $this->getConnectWritePolicyRequest($provider, $contentType);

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
     * Create request for operation 'getConnectWritePolicy'
     *
     * @param  string $provider PMS provider slug (e.g., hostaway, guesty, ownerrez) (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getConnectWritePolicy'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function getConnectWritePolicyRequest(
        string $provider,
        string $contentType = self::contentTypes['getConnectWritePolicy'][0]
    ): Request
    {

        // verify the required parameter 'provider' is set
        if ($provider === null || (is_array($provider) && count($provider) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $provider when calling getConnectWritePolicy'
            );
        }


        $resourcePath = '/v1/connect/{provider}/write-policy';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;



        // path params
        if ($provider !== null) {
            $resourcePath = str_replace(
                '{provider}',
                ObjectSerializer::toPathValue($provider),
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
     * Operation getExpediaLoginStatus
     *
     * Expedia sign-in status
     *
     * @param  string $session_id The Connect session ID (capability token). (required)
     * @param  int $account_id account_id (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getExpediaLoginStatus'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\GetExpediaLoginStatus200Response
     */
    public function getExpediaLoginStatus(
        string $session_id,
        int $account_id,
        string $contentType = self::contentTypes['getExpediaLoginStatus'][0]
    ): \Repull\Model\GetExpediaLoginStatus200Response
    {
        list($response) = $this->getExpediaLoginStatusWithHttpInfo($session_id, $account_id, $contentType);
        return $response;
    }

    /**
     * Operation getExpediaLoginStatusWithHttpInfo
     *
     * Expedia sign-in status
     *
     * @param  string $session_id The Connect session ID (capability token). (required)
     * @param  int $account_id (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getExpediaLoginStatus'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\GetExpediaLoginStatus200Response, HTTP status code, HTTP response headers (array of strings)
     */
    public function getExpediaLoginStatusWithHttpInfo(
        string $session_id,
        int $account_id,
        string $contentType = self::contentTypes['getExpediaLoginStatus'][0]
    ): array
    {
        $request = $this->getExpediaLoginStatusRequest($session_id, $account_id, $contentType);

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
                        '\Repull\Model\GetExpediaLoginStatus200Response',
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
                '\Repull\Model\GetExpediaLoginStatus200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\GetExpediaLoginStatus200Response',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation getExpediaLoginStatusAsync
     *
     * Expedia sign-in status
     *
     * @param  string $session_id The Connect session ID (capability token). (required)
     * @param  int $account_id (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getExpediaLoginStatus'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getExpediaLoginStatusAsync(
        string $session_id,
        int $account_id,
        string $contentType = self::contentTypes['getExpediaLoginStatus'][0]
    ): PromiseInterface
    {
        return $this->getExpediaLoginStatusAsyncWithHttpInfo($session_id, $account_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation getExpediaLoginStatusAsyncWithHttpInfo
     *
     * Expedia sign-in status
     *
     * @param  string $session_id The Connect session ID (capability token). (required)
     * @param  int $account_id (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getExpediaLoginStatus'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getExpediaLoginStatusAsyncWithHttpInfo(
        string $session_id,
        int $account_id,
        string $contentType = self::contentTypes['getExpediaLoginStatus'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\GetExpediaLoginStatus200Response';
        $request = $this->getExpediaLoginStatusRequest($session_id, $account_id, $contentType);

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
     * Create request for operation 'getExpediaLoginStatus'
     *
     * @param  string $session_id The Connect session ID (capability token). (required)
     * @param  int $account_id (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getExpediaLoginStatus'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function getExpediaLoginStatusRequest(
        string $session_id,
        int $account_id,
        string $contentType = self::contentTypes['getExpediaLoginStatus'][0]
    ): Request
    {

        // verify the required parameter 'session_id' is set
        if ($session_id === null || (is_array($session_id) && count($session_id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $session_id when calling getExpediaLoginStatus'
            );
        }

        // verify the required parameter 'account_id' is set
        if ($account_id === null || (is_array($account_id) && count($account_id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $account_id when calling getExpediaLoginStatus'
            );
        }


        $resourcePath = '/v1/connect/expedia-login/status';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $session_id,
            'sessionId', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            true, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $account_id,
            'accountId', // param base name
            'integer', // openApiType
            'form', // style
            true, // explode
            true, // required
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
     * Operation getPriceLabsSessionStatus
     *
     * PriceLabs session status
     *
     * @param  string $session_id session_id (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getPriceLabsSessionStatus'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\GetPriceLabsSessionStatus200Response|\Repull\Model\Error
     */
    public function getPriceLabsSessionStatus(
        string $session_id,
        string $contentType = self::contentTypes['getPriceLabsSessionStatus'][0]
    ): \Repull\Model\GetPriceLabsSessionStatus200Response|\Repull\Model\Error
    {
        list($response) = $this->getPriceLabsSessionStatusWithHttpInfo($session_id, $contentType);
        return $response;
    }

    /**
     * Operation getPriceLabsSessionStatusWithHttpInfo
     *
     * PriceLabs session status
     *
     * @param  string $session_id (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getPriceLabsSessionStatus'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\GetPriceLabsSessionStatus200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function getPriceLabsSessionStatusWithHttpInfo(
        string $session_id,
        string $contentType = self::contentTypes['getPriceLabsSessionStatus'][0]
    ): array
    {
        $request = $this->getPriceLabsSessionStatusRequest($session_id, $contentType);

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
                        '\Repull\Model\GetPriceLabsSessionStatus200Response',
                        $request,
                        $response,
                    );
                case 400:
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
                case 410:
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
                '\Repull\Model\GetPriceLabsSessionStatus200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\GetPriceLabsSessionStatus200Response',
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
                case 410:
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
     * Operation getPriceLabsSessionStatusAsync
     *
     * PriceLabs session status
     *
     * @param  string $session_id (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getPriceLabsSessionStatus'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getPriceLabsSessionStatusAsync(
        string $session_id,
        string $contentType = self::contentTypes['getPriceLabsSessionStatus'][0]
    ): PromiseInterface
    {
        return $this->getPriceLabsSessionStatusAsyncWithHttpInfo($session_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation getPriceLabsSessionStatusAsyncWithHttpInfo
     *
     * PriceLabs session status
     *
     * @param  string $session_id (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getPriceLabsSessionStatus'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getPriceLabsSessionStatusAsyncWithHttpInfo(
        string $session_id,
        string $contentType = self::contentTypes['getPriceLabsSessionStatus'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\GetPriceLabsSessionStatus200Response';
        $request = $this->getPriceLabsSessionStatusRequest($session_id, $contentType);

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
     * Create request for operation 'getPriceLabsSessionStatus'
     *
     * @param  string $session_id (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getPriceLabsSessionStatus'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function getPriceLabsSessionStatusRequest(
        string $session_id,
        string $contentType = self::contentTypes['getPriceLabsSessionStatus'][0]
    ): Request
    {

        // verify the required parameter 'session_id' is set
        if ($session_id === null || (is_array($session_id) && count($session_id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $session_id when calling getPriceLabsSessionStatus'
            );
        }


        $resourcePath = '/v1/connect/pricelabs/session';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $session_id,
            'sessionId', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            true, // required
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
     * Operation getVrboConnectImport
     *
     * Import progress of the session&#39;s Vrbo account
     *
     * @param  string $session_id session_id (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getVrboConnectImport'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\VrboImportStatus
     */
    public function getVrboConnectImport(
        string $session_id,
        string $contentType = self::contentTypes['getVrboConnectImport'][0]
    ): \Repull\Model\VrboImportStatus
    {
        list($response) = $this->getVrboConnectImportWithHttpInfo($session_id, $contentType);
        return $response;
    }

    /**
     * Operation getVrboConnectImportWithHttpInfo
     *
     * Import progress of the session&#39;s Vrbo account
     *
     * @param  string $session_id (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getVrboConnectImport'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\VrboImportStatus, HTTP status code, HTTP response headers (array of strings)
     */
    public function getVrboConnectImportWithHttpInfo(
        string $session_id,
        string $contentType = self::contentTypes['getVrboConnectImport'][0]
    ): array
    {
        $request = $this->getVrboConnectImportRequest($session_id, $contentType);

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
                        '\Repull\Model\VrboImportStatus',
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
                '\Repull\Model\VrboImportStatus',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\VrboImportStatus',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation getVrboConnectImportAsync
     *
     * Import progress of the session&#39;s Vrbo account
     *
     * @param  string $session_id (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getVrboConnectImport'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getVrboConnectImportAsync(
        string $session_id,
        string $contentType = self::contentTypes['getVrboConnectImport'][0]
    ): PromiseInterface
    {
        return $this->getVrboConnectImportAsyncWithHttpInfo($session_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation getVrboConnectImportAsyncWithHttpInfo
     *
     * Import progress of the session&#39;s Vrbo account
     *
     * @param  string $session_id (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getVrboConnectImport'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getVrboConnectImportAsyncWithHttpInfo(
        string $session_id,
        string $contentType = self::contentTypes['getVrboConnectImport'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\VrboImportStatus';
        $request = $this->getVrboConnectImportRequest($session_id, $contentType);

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
     * Create request for operation 'getVrboConnectImport'
     *
     * @param  string $session_id (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getVrboConnectImport'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function getVrboConnectImportRequest(
        string $session_id,
        string $contentType = self::contentTypes['getVrboConnectImport'][0]
    ): Request
    {

        // verify the required parameter 'session_id' is set
        if ($session_id === null || (is_array($session_id) && count($session_id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $session_id when calling getVrboConnectImport'
            );
        }


        $resourcePath = '/v1/connect/vrbo-login/session';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $session_id,
            'sessionId', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            true, // required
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
     * Operation inviteBookingExtranetUser
     *
     * Connect Booking.com by inviting a user
     *
     * @param  \Repull\Model\InviteBookingExtranetUserRequest $invite_booking_extranet_user_request invite_booking_extranet_user_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['inviteBookingExtranetUser'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\InviteBookingExtranetUser200Response
     */
    public function inviteBookingExtranetUser(
        \Repull\Model\InviteBookingExtranetUserRequest $invite_booking_extranet_user_request,
        string $contentType = self::contentTypes['inviteBookingExtranetUser'][0]
    ): \Repull\Model\InviteBookingExtranetUser200Response
    {
        list($response) = $this->inviteBookingExtranetUserWithHttpInfo($invite_booking_extranet_user_request, $contentType);
        return $response;
    }

    /**
     * Operation inviteBookingExtranetUserWithHttpInfo
     *
     * Connect Booking.com by inviting a user
     *
     * @param  \Repull\Model\InviteBookingExtranetUserRequest $invite_booking_extranet_user_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['inviteBookingExtranetUser'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\InviteBookingExtranetUser200Response, HTTP status code, HTTP response headers (array of strings)
     */
    public function inviteBookingExtranetUserWithHttpInfo(
        \Repull\Model\InviteBookingExtranetUserRequest $invite_booking_extranet_user_request,
        string $contentType = self::contentTypes['inviteBookingExtranetUser'][0]
    ): array
    {
        $request = $this->inviteBookingExtranetUserRequest($invite_booking_extranet_user_request, $contentType);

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
                        '\Repull\Model\InviteBookingExtranetUser200Response',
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
                '\Repull\Model\InviteBookingExtranetUser200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\InviteBookingExtranetUser200Response',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation inviteBookingExtranetUserAsync
     *
     * Connect Booking.com by inviting a user
     *
     * @param  \Repull\Model\InviteBookingExtranetUserRequest $invite_booking_extranet_user_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['inviteBookingExtranetUser'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function inviteBookingExtranetUserAsync(
        \Repull\Model\InviteBookingExtranetUserRequest $invite_booking_extranet_user_request,
        string $contentType = self::contentTypes['inviteBookingExtranetUser'][0]
    ): PromiseInterface
    {
        return $this->inviteBookingExtranetUserAsyncWithHttpInfo($invite_booking_extranet_user_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation inviteBookingExtranetUserAsyncWithHttpInfo
     *
     * Connect Booking.com by inviting a user
     *
     * @param  \Repull\Model\InviteBookingExtranetUserRequest $invite_booking_extranet_user_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['inviteBookingExtranetUser'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function inviteBookingExtranetUserAsyncWithHttpInfo(
        \Repull\Model\InviteBookingExtranetUserRequest $invite_booking_extranet_user_request,
        string $contentType = self::contentTypes['inviteBookingExtranetUser'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\InviteBookingExtranetUser200Response';
        $request = $this->inviteBookingExtranetUserRequest($invite_booking_extranet_user_request, $contentType);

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
     * Create request for operation 'inviteBookingExtranetUser'
     *
     * @param  \Repull\Model\InviteBookingExtranetUserRequest $invite_booking_extranet_user_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['inviteBookingExtranetUser'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function inviteBookingExtranetUserRequest(
        \Repull\Model\InviteBookingExtranetUserRequest $invite_booking_extranet_user_request,
        string $contentType = self::contentTypes['inviteBookingExtranetUser'][0]
    ): Request
    {

        // verify the required parameter 'invite_booking_extranet_user_request' is set
        if ($invite_booking_extranet_user_request === null || (is_array($invite_booking_extranet_user_request) && count($invite_booking_extranet_user_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $invite_booking_extranet_user_request when calling inviteBookingExtranetUser'
            );
        }


        $resourcePath = '/v1/connect/booking-extranet-login/invite';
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
        if (isset($invite_booking_extranet_user_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($invite_booking_extranet_user_request));
            } else {
                $httpBody = $invite_booking_extranet_user_request;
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
     * Operation listConnectBookingRooms
     *
     * List Booking.com rooms imported for a Connect session
     *
     * @param  string $session_id The Connect session ID returned by &#x60;createConnectSession&#x60;. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listConnectBookingRooms'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\BookingConnectRoomsResponse|\Repull\Model\Error
     */
    public function listConnectBookingRooms(
        string $session_id,
        string $contentType = self::contentTypes['listConnectBookingRooms'][0]
    ): \Repull\Model\BookingConnectRoomsResponse|\Repull\Model\Error
    {
        list($response) = $this->listConnectBookingRoomsWithHttpInfo($session_id, $contentType);
        return $response;
    }

    /**
     * Operation listConnectBookingRoomsWithHttpInfo
     *
     * List Booking.com rooms imported for a Connect session
     *
     * @param  string $session_id The Connect session ID returned by &#x60;createConnectSession&#x60;. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listConnectBookingRooms'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\BookingConnectRoomsResponse|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function listConnectBookingRoomsWithHttpInfo(
        string $session_id,
        string $contentType = self::contentTypes['listConnectBookingRooms'][0]
    ): array
    {
        $request = $this->listConnectBookingRoomsRequest($session_id, $contentType);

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
                        '\Repull\Model\BookingConnectRoomsResponse',
                        $request,
                        $response,
                    );
                case 400:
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
                case 410:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 425:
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
                '\Repull\Model\BookingConnectRoomsResponse',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\BookingConnectRoomsResponse',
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
                case 410:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 425:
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
     * Operation listConnectBookingRoomsAsync
     *
     * List Booking.com rooms imported for a Connect session
     *
     * @param  string $session_id The Connect session ID returned by &#x60;createConnectSession&#x60;. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listConnectBookingRooms'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function listConnectBookingRoomsAsync(
        string $session_id,
        string $contentType = self::contentTypes['listConnectBookingRooms'][0]
    ): PromiseInterface
    {
        return $this->listConnectBookingRoomsAsyncWithHttpInfo($session_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation listConnectBookingRoomsAsyncWithHttpInfo
     *
     * List Booking.com rooms imported for a Connect session
     *
     * @param  string $session_id The Connect session ID returned by &#x60;createConnectSession&#x60;. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listConnectBookingRooms'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function listConnectBookingRoomsAsyncWithHttpInfo(
        string $session_id,
        string $contentType = self::contentTypes['listConnectBookingRooms'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\BookingConnectRoomsResponse';
        $request = $this->listConnectBookingRoomsRequest($session_id, $contentType);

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
     * Create request for operation 'listConnectBookingRooms'
     *
     * @param  string $session_id The Connect session ID returned by &#x60;createConnectSession&#x60;. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listConnectBookingRooms'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function listConnectBookingRoomsRequest(
        string $session_id,
        string $contentType = self::contentTypes['listConnectBookingRooms'][0]
    ): Request
    {

        // verify the required parameter 'session_id' is set
        if ($session_id === null || (is_array($session_id) && count($session_id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $session_id when calling listConnectBookingRooms'
            );
        }


        $resourcePath = '/v1/connect/booking/rooms';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $session_id,
            'sessionId', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            true, // required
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
     * Operation listConnectProviders
     *
     * List Connect channels
     *
     * @param  bool|null $include_request_only Also return the PMSes Repull doesn&#39;t connect yet (&#x60;status: request-only&#x60;), for a picker you render yourself for a session created with &#x60;includeRequestOnly&#x60;. (optional, default to false)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listConnectProviders'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\ConnectProviderListResponse
     */
    public function listConnectProviders(
        ?bool $include_request_only = false,
        string $contentType = self::contentTypes['listConnectProviders'][0]
    ): \Repull\Model\ConnectProviderListResponse
    {
        list($response) = $this->listConnectProvidersWithHttpInfo($include_request_only, $contentType);
        return $response;
    }

    /**
     * Operation listConnectProvidersWithHttpInfo
     *
     * List Connect channels
     *
     * @param  bool|null $include_request_only Also return the PMSes Repull doesn&#39;t connect yet (&#x60;status: request-only&#x60;), for a picker you render yourself for a session created with &#x60;includeRequestOnly&#x60;. (optional, default to false)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listConnectProviders'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\ConnectProviderListResponse, HTTP status code, HTTP response headers (array of strings)
     */
    public function listConnectProvidersWithHttpInfo(
        ?bool $include_request_only = false,
        string $contentType = self::contentTypes['listConnectProviders'][0]
    ): array
    {
        $request = $this->listConnectProvidersRequest($include_request_only, $contentType);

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
                        '\Repull\Model\ConnectProviderListResponse',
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
                '\Repull\Model\ConnectProviderListResponse',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\ConnectProviderListResponse',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation listConnectProvidersAsync
     *
     * List Connect channels
     *
     * @param  bool|null $include_request_only Also return the PMSes Repull doesn&#39;t connect yet (&#x60;status: request-only&#x60;), for a picker you render yourself for a session created with &#x60;includeRequestOnly&#x60;. (optional, default to false)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listConnectProviders'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function listConnectProvidersAsync(
        ?bool $include_request_only = false,
        string $contentType = self::contentTypes['listConnectProviders'][0]
    ): PromiseInterface
    {
        return $this->listConnectProvidersAsyncWithHttpInfo($include_request_only, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation listConnectProvidersAsyncWithHttpInfo
     *
     * List Connect channels
     *
     * @param  bool|null $include_request_only Also return the PMSes Repull doesn&#39;t connect yet (&#x60;status: request-only&#x60;), for a picker you render yourself for a session created with &#x60;includeRequestOnly&#x60;. (optional, default to false)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listConnectProviders'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function listConnectProvidersAsyncWithHttpInfo(
        ?bool $include_request_only = false,
        string $contentType = self::contentTypes['listConnectProviders'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\ConnectProviderListResponse';
        $request = $this->listConnectProvidersRequest($include_request_only, $contentType);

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
     * Create request for operation 'listConnectProviders'
     *
     * @param  bool|null $include_request_only Also return the PMSes Repull doesn&#39;t connect yet (&#x60;status: request-only&#x60;), for a picker you render yourself for a session created with &#x60;includeRequestOnly&#x60;. (optional, default to false)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listConnectProviders'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function listConnectProvidersRequest(
        ?bool $include_request_only = false,
        string $contentType = self::contentTypes['listConnectProviders'][0]
    ): Request
    {



        $resourcePath = '/v1/connect/providers';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $include_request_only,
            'includeRequestOnly', // param base name
            'boolean', // openApiType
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
     * Operation listConnections
     *
     * List PMS/OTA connections
     *
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listConnections'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\ConnectionListResponse
     */
    public function listConnections(
        string $contentType = self::contentTypes['listConnections'][0]
    ): \Repull\Model\ConnectionListResponse
    {
        list($response) = $this->listConnectionsWithHttpInfo($contentType);
        return $response;
    }

    /**
     * Operation listConnectionsWithHttpInfo
     *
     * List PMS/OTA connections
     *
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listConnections'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\ConnectionListResponse, HTTP status code, HTTP response headers (array of strings)
     */
    public function listConnectionsWithHttpInfo(
        string $contentType = self::contentTypes['listConnections'][0]
    ): array
    {
        $request = $this->listConnectionsRequest($contentType);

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
                        '\Repull\Model\ConnectionListResponse',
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
                '\Repull\Model\ConnectionListResponse',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\ConnectionListResponse',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation listConnectionsAsync
     *
     * List PMS/OTA connections
     *
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listConnections'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function listConnectionsAsync(
        string $contentType = self::contentTypes['listConnections'][0]
    ): PromiseInterface
    {
        return $this->listConnectionsAsyncWithHttpInfo($contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation listConnectionsAsyncWithHttpInfo
     *
     * List PMS/OTA connections
     *
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listConnections'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function listConnectionsAsyncWithHttpInfo(
        string $contentType = self::contentTypes['listConnections'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\ConnectionListResponse';
        $request = $this->listConnectionsRequest($contentType);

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
     * Create request for operation 'listConnections'
     *
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listConnections'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function listConnectionsRequest(
        string $contentType = self::contentTypes['listConnections'][0]
    ): Request
    {


        $resourcePath = '/v1/connect';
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
     * Operation listTiketConnectRooms
     *
     * List the room types of the tiket.com property in a Connect session
     *
     * @param  string $session_id Connect session id. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listTiketConnectRooms'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\TiketConnectRoomsResponse|\Repull\Model\Error
     */
    public function listTiketConnectRooms(
        string $session_id,
        string $contentType = self::contentTypes['listTiketConnectRooms'][0]
    ): \Repull\Model\TiketConnectRoomsResponse|\Repull\Model\Error
    {
        list($response) = $this->listTiketConnectRoomsWithHttpInfo($session_id, $contentType);
        return $response;
    }

    /**
     * Operation listTiketConnectRoomsWithHttpInfo
     *
     * List the room types of the tiket.com property in a Connect session
     *
     * @param  string $session_id Connect session id. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listTiketConnectRooms'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\TiketConnectRoomsResponse|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function listTiketConnectRoomsWithHttpInfo(
        string $session_id,
        string $contentType = self::contentTypes['listTiketConnectRooms'][0]
    ): array
    {
        $request = $this->listTiketConnectRoomsRequest($session_id, $contentType);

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
                        '\Repull\Model\TiketConnectRoomsResponse',
                        $request,
                        $response,
                    );
                case 400:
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
                case 410:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 425:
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
                '\Repull\Model\TiketConnectRoomsResponse',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\TiketConnectRoomsResponse',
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
                case 410:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 425:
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
     * Operation listTiketConnectRoomsAsync
     *
     * List the room types of the tiket.com property in a Connect session
     *
     * @param  string $session_id Connect session id. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listTiketConnectRooms'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function listTiketConnectRoomsAsync(
        string $session_id,
        string $contentType = self::contentTypes['listTiketConnectRooms'][0]
    ): PromiseInterface
    {
        return $this->listTiketConnectRoomsAsyncWithHttpInfo($session_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation listTiketConnectRoomsAsyncWithHttpInfo
     *
     * List the room types of the tiket.com property in a Connect session
     *
     * @param  string $session_id Connect session id. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listTiketConnectRooms'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function listTiketConnectRoomsAsyncWithHttpInfo(
        string $session_id,
        string $contentType = self::contentTypes['listTiketConnectRooms'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\TiketConnectRoomsResponse';
        $request = $this->listTiketConnectRoomsRequest($session_id, $contentType);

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
     * Create request for operation 'listTiketConnectRooms'
     *
     * @param  string $session_id Connect session id. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listTiketConnectRooms'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function listTiketConnectRoomsRequest(
        string $session_id,
        string $contentType = self::contentTypes['listTiketConnectRooms'][0]
    ): Request
    {

        // verify the required parameter 'session_id' is set
        if ($session_id === null || (is_array($session_id) && count($session_id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $session_id when calling listTiketConnectRooms'
            );
        }


        $resourcePath = '/v1/connect/tiket/rooms';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $session_id,
            'sessionId', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            true, // required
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
     * Operation mapConnectBookingRooms
     *
     * Submit room→listing mappings for a Booking.com Connect session
     *
     * @param  \Repull\Model\MapConnectBookingRoomsRequest $map_connect_booking_rooms_request map_connect_booking_rooms_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['mapConnectBookingRooms'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\MapConnectBookingRoomsResponse|\Repull\Model\Error
     */
    public function mapConnectBookingRooms(
        \Repull\Model\MapConnectBookingRoomsRequest $map_connect_booking_rooms_request,
        string $contentType = self::contentTypes['mapConnectBookingRooms'][0]
    ): \Repull\Model\MapConnectBookingRoomsResponse|\Repull\Model\Error
    {
        list($response) = $this->mapConnectBookingRoomsWithHttpInfo($map_connect_booking_rooms_request, $contentType);
        return $response;
    }

    /**
     * Operation mapConnectBookingRoomsWithHttpInfo
     *
     * Submit room→listing mappings for a Booking.com Connect session
     *
     * @param  \Repull\Model\MapConnectBookingRoomsRequest $map_connect_booking_rooms_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['mapConnectBookingRooms'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\MapConnectBookingRoomsResponse|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function mapConnectBookingRoomsWithHttpInfo(
        \Repull\Model\MapConnectBookingRoomsRequest $map_connect_booking_rooms_request,
        string $contentType = self::contentTypes['mapConnectBookingRooms'][0]
    ): array
    {
        $request = $this->mapConnectBookingRoomsRequest($map_connect_booking_rooms_request, $contentType);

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
                        '\Repull\Model\MapConnectBookingRoomsResponse',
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
                case 410:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 425:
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
                '\Repull\Model\MapConnectBookingRoomsResponse',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\MapConnectBookingRoomsResponse',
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
                case 410:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 425:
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
     * Operation mapConnectBookingRoomsAsync
     *
     * Submit room→listing mappings for a Booking.com Connect session
     *
     * @param  \Repull\Model\MapConnectBookingRoomsRequest $map_connect_booking_rooms_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['mapConnectBookingRooms'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function mapConnectBookingRoomsAsync(
        \Repull\Model\MapConnectBookingRoomsRequest $map_connect_booking_rooms_request,
        string $contentType = self::contentTypes['mapConnectBookingRooms'][0]
    ): PromiseInterface
    {
        return $this->mapConnectBookingRoomsAsyncWithHttpInfo($map_connect_booking_rooms_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation mapConnectBookingRoomsAsyncWithHttpInfo
     *
     * Submit room→listing mappings for a Booking.com Connect session
     *
     * @param  \Repull\Model\MapConnectBookingRoomsRequest $map_connect_booking_rooms_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['mapConnectBookingRooms'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function mapConnectBookingRoomsAsyncWithHttpInfo(
        \Repull\Model\MapConnectBookingRoomsRequest $map_connect_booking_rooms_request,
        string $contentType = self::contentTypes['mapConnectBookingRooms'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\MapConnectBookingRoomsResponse';
        $request = $this->mapConnectBookingRoomsRequest($map_connect_booking_rooms_request, $contentType);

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
     * Create request for operation 'mapConnectBookingRooms'
     *
     * @param  \Repull\Model\MapConnectBookingRoomsRequest $map_connect_booking_rooms_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['mapConnectBookingRooms'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function mapConnectBookingRoomsRequest(
        \Repull\Model\MapConnectBookingRoomsRequest $map_connect_booking_rooms_request,
        string $contentType = self::contentTypes['mapConnectBookingRooms'][0]
    ): Request
    {

        // verify the required parameter 'map_connect_booking_rooms_request' is set
        if ($map_connect_booking_rooms_request === null || (is_array($map_connect_booking_rooms_request) && count($map_connect_booking_rooms_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $map_connect_booking_rooms_request when calling mapConnectBookingRooms'
            );
        }


        $resourcePath = '/v1/connect/booking/map-rooms';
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
        if (isset($map_connect_booking_rooms_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($map_connect_booking_rooms_request));
            } else {
                $httpBody = $map_connect_booking_rooms_request;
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
     * Operation mapTiketConnectRooms
     *
     * Map tiket.com room types to listings in a Connect session
     *
     * @param  \Repull\Model\MapTiketConnectRoomsRequest $map_tiket_connect_rooms_request map_tiket_connect_rooms_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['mapTiketConnectRooms'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\TiketConnectMapRoomsResponse|\Repull\Model\Error
     */
    public function mapTiketConnectRooms(
        \Repull\Model\MapTiketConnectRoomsRequest $map_tiket_connect_rooms_request,
        string $contentType = self::contentTypes['mapTiketConnectRooms'][0]
    ): \Repull\Model\TiketConnectMapRoomsResponse|\Repull\Model\Error
    {
        list($response) = $this->mapTiketConnectRoomsWithHttpInfo($map_tiket_connect_rooms_request, $contentType);
        return $response;
    }

    /**
     * Operation mapTiketConnectRoomsWithHttpInfo
     *
     * Map tiket.com room types to listings in a Connect session
     *
     * @param  \Repull\Model\MapTiketConnectRoomsRequest $map_tiket_connect_rooms_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['mapTiketConnectRooms'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\TiketConnectMapRoomsResponse|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function mapTiketConnectRoomsWithHttpInfo(
        \Repull\Model\MapTiketConnectRoomsRequest $map_tiket_connect_rooms_request,
        string $contentType = self::contentTypes['mapTiketConnectRooms'][0]
    ): array
    {
        $request = $this->mapTiketConnectRoomsRequest($map_tiket_connect_rooms_request, $contentType);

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
                        '\Repull\Model\TiketConnectMapRoomsResponse',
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
                case 410:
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
                '\Repull\Model\TiketConnectMapRoomsResponse',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\TiketConnectMapRoomsResponse',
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
                case 410:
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
     * Operation mapTiketConnectRoomsAsync
     *
     * Map tiket.com room types to listings in a Connect session
     *
     * @param  \Repull\Model\MapTiketConnectRoomsRequest $map_tiket_connect_rooms_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['mapTiketConnectRooms'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function mapTiketConnectRoomsAsync(
        \Repull\Model\MapTiketConnectRoomsRequest $map_tiket_connect_rooms_request,
        string $contentType = self::contentTypes['mapTiketConnectRooms'][0]
    ): PromiseInterface
    {
        return $this->mapTiketConnectRoomsAsyncWithHttpInfo($map_tiket_connect_rooms_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation mapTiketConnectRoomsAsyncWithHttpInfo
     *
     * Map tiket.com room types to listings in a Connect session
     *
     * @param  \Repull\Model\MapTiketConnectRoomsRequest $map_tiket_connect_rooms_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['mapTiketConnectRooms'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function mapTiketConnectRoomsAsyncWithHttpInfo(
        \Repull\Model\MapTiketConnectRoomsRequest $map_tiket_connect_rooms_request,
        string $contentType = self::contentTypes['mapTiketConnectRooms'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\TiketConnectMapRoomsResponse';
        $request = $this->mapTiketConnectRoomsRequest($map_tiket_connect_rooms_request, $contentType);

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
     * Create request for operation 'mapTiketConnectRooms'
     *
     * @param  \Repull\Model\MapTiketConnectRoomsRequest $map_tiket_connect_rooms_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['mapTiketConnectRooms'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function mapTiketConnectRoomsRequest(
        \Repull\Model\MapTiketConnectRoomsRequest $map_tiket_connect_rooms_request,
        string $contentType = self::contentTypes['mapTiketConnectRooms'][0]
    ): Request
    {

        // verify the required parameter 'map_tiket_connect_rooms_request' is set
        if ($map_tiket_connect_rooms_request === null || (is_array($map_tiket_connect_rooms_request) && count($map_tiket_connect_rooms_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $map_tiket_connect_rooms_request when calling mapTiketConnectRooms'
            );
        }


        $resourcePath = '/v1/connect/tiket/map-rooms';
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
        if (isset($map_tiket_connect_rooms_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($map_tiket_connect_rooms_request));
            } else {
                $httpBody = $map_tiket_connect_rooms_request;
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
     * Operation recheckBookingExtranetLogin
     *
     * Re-check Booking.com direct-login permissions
     *
     * @param  \Repull\Model\RecheckBookingExtranetLoginRequest $recheck_booking_extranet_login_request recheck_booking_extranet_login_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['recheckBookingExtranetLogin'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\RecheckBookingExtranetLogin200Response|\Repull\Model\Error
     */
    public function recheckBookingExtranetLogin(
        \Repull\Model\RecheckBookingExtranetLoginRequest $recheck_booking_extranet_login_request,
        string $contentType = self::contentTypes['recheckBookingExtranetLogin'][0]
    ): \Repull\Model\RecheckBookingExtranetLogin200Response|\Repull\Model\Error
    {
        list($response) = $this->recheckBookingExtranetLoginWithHttpInfo($recheck_booking_extranet_login_request, $contentType);
        return $response;
    }

    /**
     * Operation recheckBookingExtranetLoginWithHttpInfo
     *
     * Re-check Booking.com direct-login permissions
     *
     * @param  \Repull\Model\RecheckBookingExtranetLoginRequest $recheck_booking_extranet_login_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['recheckBookingExtranetLogin'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\RecheckBookingExtranetLogin200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function recheckBookingExtranetLoginWithHttpInfo(
        \Repull\Model\RecheckBookingExtranetLoginRequest $recheck_booking_extranet_login_request,
        string $contentType = self::contentTypes['recheckBookingExtranetLogin'][0]
    ): array
    {
        $request = $this->recheckBookingExtranetLoginRequest($recheck_booking_extranet_login_request, $contentType);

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
                        '\Repull\Model\RecheckBookingExtranetLogin200Response',
                        $request,
                        $response,
                    );
                case 400:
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
                case 410:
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
                '\Repull\Model\RecheckBookingExtranetLogin200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\RecheckBookingExtranetLogin200Response',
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
                case 410:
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
            }
        
            throw $e;
        }
    }

    /**
     * Operation recheckBookingExtranetLoginAsync
     *
     * Re-check Booking.com direct-login permissions
     *
     * @param  \Repull\Model\RecheckBookingExtranetLoginRequest $recheck_booking_extranet_login_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['recheckBookingExtranetLogin'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function recheckBookingExtranetLoginAsync(
        \Repull\Model\RecheckBookingExtranetLoginRequest $recheck_booking_extranet_login_request,
        string $contentType = self::contentTypes['recheckBookingExtranetLogin'][0]
    ): PromiseInterface
    {
        return $this->recheckBookingExtranetLoginAsyncWithHttpInfo($recheck_booking_extranet_login_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation recheckBookingExtranetLoginAsyncWithHttpInfo
     *
     * Re-check Booking.com direct-login permissions
     *
     * @param  \Repull\Model\RecheckBookingExtranetLoginRequest $recheck_booking_extranet_login_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['recheckBookingExtranetLogin'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function recheckBookingExtranetLoginAsyncWithHttpInfo(
        \Repull\Model\RecheckBookingExtranetLoginRequest $recheck_booking_extranet_login_request,
        string $contentType = self::contentTypes['recheckBookingExtranetLogin'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\RecheckBookingExtranetLogin200Response';
        $request = $this->recheckBookingExtranetLoginRequest($recheck_booking_extranet_login_request, $contentType);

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
     * Create request for operation 'recheckBookingExtranetLogin'
     *
     * @param  \Repull\Model\RecheckBookingExtranetLoginRequest $recheck_booking_extranet_login_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['recheckBookingExtranetLogin'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function recheckBookingExtranetLoginRequest(
        \Repull\Model\RecheckBookingExtranetLoginRequest $recheck_booking_extranet_login_request,
        string $contentType = self::contentTypes['recheckBookingExtranetLogin'][0]
    ): Request
    {

        // verify the required parameter 'recheck_booking_extranet_login_request' is set
        if ($recheck_booking_extranet_login_request === null || (is_array($recheck_booking_extranet_login_request) && count($recheck_booking_extranet_login_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $recheck_booking_extranet_login_request when calling recheckBookingExtranetLogin'
            );
        }


        $resourcePath = '/v1/connect/booking-extranet-login/recheck';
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
        if (isset($recheck_booking_extranet_login_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($recheck_booking_extranet_login_request));
            } else {
                $httpBody = $recheck_booking_extranet_login_request;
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
     * Operation rentalReadyConnectCallback
     *
     * RentalReady OAuth callback
     *
     * @param  string $state The signed Connect state Repull sent to RentalReady. (required)
     * @param  string|null $code Authorization code from RentalReady. (optional)
     * @param  string|null $error Set by RentalReady when the host denied access (&#x60;access_denied&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['rentalReadyConnectCallback'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return void
     */
    public function rentalReadyConnectCallback(
        string $state,
        ?string $code = null,
        ?string $error = null,
        string $contentType = self::contentTypes['rentalReadyConnectCallback'][0]
    ): void
    {
        $this->rentalReadyConnectCallbackWithHttpInfo($state, $code, $error, $contentType);
    }

    /**
     * Operation rentalReadyConnectCallbackWithHttpInfo
     *
     * RentalReady OAuth callback
     *
     * @param  string $state The signed Connect state Repull sent to RentalReady. (required)
     * @param  string|null $code Authorization code from RentalReady. (optional)
     * @param  string|null $error Set by RentalReady when the host denied access (&#x60;access_denied&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['rentalReadyConnectCallback'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of null, HTTP status code, HTTP response headers (array of strings)
     */
    public function rentalReadyConnectCallbackWithHttpInfo(
        string $state,
        ?string $code = null,
        ?string $error = null,
        string $contentType = self::contentTypes['rentalReadyConnectCallback'][0]
    ): array
    {
        $request = $this->rentalReadyConnectCallbackRequest($state, $code, $error, $contentType);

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


            return [null, $statusCode, $response->getHeaders()];
        } catch (ApiException $e) {
            switch ($e->getCode()) {
            }
        
            throw $e;
        }
    }

    /**
     * Operation rentalReadyConnectCallbackAsync
     *
     * RentalReady OAuth callback
     *
     * @param  string $state The signed Connect state Repull sent to RentalReady. (required)
     * @param  string|null $code Authorization code from RentalReady. (optional)
     * @param  string|null $error Set by RentalReady when the host denied access (&#x60;access_denied&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['rentalReadyConnectCallback'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function rentalReadyConnectCallbackAsync(
        string $state,
        ?string $code = null,
        ?string $error = null,
        string $contentType = self::contentTypes['rentalReadyConnectCallback'][0]
    ): PromiseInterface
    {
        return $this->rentalReadyConnectCallbackAsyncWithHttpInfo($state, $code, $error, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation rentalReadyConnectCallbackAsyncWithHttpInfo
     *
     * RentalReady OAuth callback
     *
     * @param  string $state The signed Connect state Repull sent to RentalReady. (required)
     * @param  string|null $code Authorization code from RentalReady. (optional)
     * @param  string|null $error Set by RentalReady when the host denied access (&#x60;access_denied&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['rentalReadyConnectCallback'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function rentalReadyConnectCallbackAsyncWithHttpInfo(
        string $state,
        ?string $code = null,
        ?string $error = null,
        string $contentType = self::contentTypes['rentalReadyConnectCallback'][0]
    ): PromiseInterface
    {
        $returnType = '';
        $request = $this->rentalReadyConnectCallbackRequest($state, $code, $error, $contentType);

        return $this->client
            ->sendAsync($request, $this->createHttpClientOption())
            ->then(
                function ($response) use ($returnType) {
                    return [null, $response->getStatusCode(), $response->getHeaders()];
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
     * Create request for operation 'rentalReadyConnectCallback'
     *
     * @param  string $state The signed Connect state Repull sent to RentalReady. (required)
     * @param  string|null $code Authorization code from RentalReady. (optional)
     * @param  string|null $error Set by RentalReady when the host denied access (&#x60;access_denied&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['rentalReadyConnectCallback'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function rentalReadyConnectCallbackRequest(
        string $state,
        ?string $code = null,
        ?string $error = null,
        string $contentType = self::contentTypes['rentalReadyConnectCallback'][0]
    ): Request
    {

        // verify the required parameter 'state' is set
        if ($state === null || (is_array($state) && count($state) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $state when calling rentalReadyConnectCallback'
            );
        }




        $resourcePath = '/v1/connect/rentalready/callback';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $code,
            'code', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $state,
            'state', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            true, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $error,
            'error', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);




        $headers = $this->headerSelector->selectHeaders(
            [],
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
     * Operation resumeConnect
     *
     * Open a connection&#39;s fix link
     *
     * @param  string $t The signed resume token, exactly as it appears in the connection&#39;s &#x60;fixUrl&#x60;. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['resumeConnect'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\ResumeConnect400Response|\Repull\Model\ResumeConnect500Response|null
     */
    public function resumeConnect(
        string $t,
        string $contentType = self::contentTypes['resumeConnect'][0]
    ): \Repull\Model\ResumeConnect400Response|\Repull\Model\ResumeConnect500Response|null
    {
        list($response) = $this->resumeConnectWithHttpInfo($t, $contentType);
        return $response;
    }

    /**
     * Operation resumeConnectWithHttpInfo
     *
     * Open a connection&#39;s fix link
     *
     * @param  string $t The signed resume token, exactly as it appears in the connection&#39;s &#x60;fixUrl&#x60;. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['resumeConnect'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of null, HTTP status code, HTTP response headers (array of strings)
     */
    public function resumeConnectWithHttpInfo(
        string $t,
        string $contentType = self::contentTypes['resumeConnect'][0]
    ): array
    {
        $request = $this->resumeConnectRequest($t, $contentType);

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


            return [null, $statusCode, $response->getHeaders()];
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 400:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\ResumeConnect400Response',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 500:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\ResumeConnect500Response',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation resumeConnectAsync
     *
     * Open a connection&#39;s fix link
     *
     * @param  string $t The signed resume token, exactly as it appears in the connection&#39;s &#x60;fixUrl&#x60;. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['resumeConnect'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function resumeConnectAsync(
        string $t,
        string $contentType = self::contentTypes['resumeConnect'][0]
    ): PromiseInterface
    {
        return $this->resumeConnectAsyncWithHttpInfo($t, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation resumeConnectAsyncWithHttpInfo
     *
     * Open a connection&#39;s fix link
     *
     * @param  string $t The signed resume token, exactly as it appears in the connection&#39;s &#x60;fixUrl&#x60;. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['resumeConnect'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function resumeConnectAsyncWithHttpInfo(
        string $t,
        string $contentType = self::contentTypes['resumeConnect'][0]
    ): PromiseInterface
    {
        $returnType = '';
        $request = $this->resumeConnectRequest($t, $contentType);

        return $this->client
            ->sendAsync($request, $this->createHttpClientOption())
            ->then(
                function ($response) use ($returnType) {
                    return [null, $response->getStatusCode(), $response->getHeaders()];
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
     * Create request for operation 'resumeConnect'
     *
     * @param  string $t The signed resume token, exactly as it appears in the connection&#39;s &#x60;fixUrl&#x60;. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['resumeConnect'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function resumeConnectRequest(
        string $t,
        string $contentType = self::contentTypes['resumeConnect'][0]
    ): Request
    {

        // verify the required parameter 't' is set
        if ($t === null || (is_array($t) && count($t) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $t when calling resumeConnect'
            );
        }


        $resourcePath = '/v1/connect/resume';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $t,
            't', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            true, // required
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
     * Operation searchConnectSessionListingOptions
     *
     * Search listings for a Connect mapping picker
     *
     * @param  string $session_id session_id (required)
     * @param  string|null $q q (optional)
     * @param  int|null $limit limit (optional, default to 20)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['searchConnectSessionListingOptions'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\SearchConnectSessionListingOptions200Response
     */
    public function searchConnectSessionListingOptions(
        string $session_id,
        ?string $q = null,
        ?int $limit = 20,
        string $contentType = self::contentTypes['searchConnectSessionListingOptions'][0]
    ): \Repull\Model\SearchConnectSessionListingOptions200Response
    {
        list($response) = $this->searchConnectSessionListingOptionsWithHttpInfo($session_id, $q, $limit, $contentType);
        return $response;
    }

    /**
     * Operation searchConnectSessionListingOptionsWithHttpInfo
     *
     * Search listings for a Connect mapping picker
     *
     * @param  string $session_id (required)
     * @param  string|null $q (optional)
     * @param  int|null $limit (optional, default to 20)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['searchConnectSessionListingOptions'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\SearchConnectSessionListingOptions200Response, HTTP status code, HTTP response headers (array of strings)
     */
    public function searchConnectSessionListingOptionsWithHttpInfo(
        string $session_id,
        ?string $q = null,
        ?int $limit = 20,
        string $contentType = self::contentTypes['searchConnectSessionListingOptions'][0]
    ): array
    {
        $request = $this->searchConnectSessionListingOptionsRequest($session_id, $q, $limit, $contentType);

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
                        '\Repull\Model\SearchConnectSessionListingOptions200Response',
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
                '\Repull\Model\SearchConnectSessionListingOptions200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\SearchConnectSessionListingOptions200Response',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation searchConnectSessionListingOptionsAsync
     *
     * Search listings for a Connect mapping picker
     *
     * @param  string $session_id (required)
     * @param  string|null $q (optional)
     * @param  int|null $limit (optional, default to 20)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['searchConnectSessionListingOptions'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function searchConnectSessionListingOptionsAsync(
        string $session_id,
        ?string $q = null,
        ?int $limit = 20,
        string $contentType = self::contentTypes['searchConnectSessionListingOptions'][0]
    ): PromiseInterface
    {
        return $this->searchConnectSessionListingOptionsAsyncWithHttpInfo($session_id, $q, $limit, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation searchConnectSessionListingOptionsAsyncWithHttpInfo
     *
     * Search listings for a Connect mapping picker
     *
     * @param  string $session_id (required)
     * @param  string|null $q (optional)
     * @param  int|null $limit (optional, default to 20)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['searchConnectSessionListingOptions'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function searchConnectSessionListingOptionsAsyncWithHttpInfo(
        string $session_id,
        ?string $q = null,
        ?int $limit = 20,
        string $contentType = self::contentTypes['searchConnectSessionListingOptions'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\SearchConnectSessionListingOptions200Response';
        $request = $this->searchConnectSessionListingOptionsRequest($session_id, $q, $limit, $contentType);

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
     * Create request for operation 'searchConnectSessionListingOptions'
     *
     * @param  string $session_id (required)
     * @param  string|null $q (optional)
     * @param  int|null $limit (optional, default to 20)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['searchConnectSessionListingOptions'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function searchConnectSessionListingOptionsRequest(
        string $session_id,
        ?string $q = null,
        ?int $limit = 20,
        string $contentType = self::contentTypes['searchConnectSessionListingOptions'][0]
    ): Request
    {

        // verify the required parameter 'session_id' is set
        if ($session_id === null || (is_array($session_id) && count($session_id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $session_id when calling searchConnectSessionListingOptions'
            );
        }


        if ($limit !== null && $limit > 50) {
            throw new InvalidArgumentException('invalid value for "$limit" when calling ConnectApi.searchConnectSessionListingOptions, must be smaller than or equal to 50.');
        }
        if ($limit !== null && $limit < 1) {
            throw new InvalidArgumentException('invalid value for "$limit" when calling ConnectApi.searchConnectSessionListingOptions, must be bigger than or equal to 1.');
        }
        

        $resourcePath = '/v1/connect/sessions/{sessionId}/listing-options';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $q,
            'q', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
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


        // path params
        if ($session_id !== null) {
            $resourcePath = str_replace(
                '{sessionId}',
                ObjectSerializer::toPathValue($session_id),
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
     * Operation selectConnectProvider
     *
     * Bind a picker session to a provider
     *
     * @param  string $session_id The picker session ID returned by &#x60;createConnectSession&#x60;. (required)
     * @param  \Repull\Model\SelectConnectProviderRequest $select_connect_provider_request select_connect_provider_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['selectConnectProvider'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\SelectProviderResponse
     */
    public function selectConnectProvider(
        string $session_id,
        \Repull\Model\SelectConnectProviderRequest $select_connect_provider_request,
        string $contentType = self::contentTypes['selectConnectProvider'][0]
    ): \Repull\Model\SelectProviderResponse
    {
        list($response) = $this->selectConnectProviderWithHttpInfo($session_id, $select_connect_provider_request, $contentType);
        return $response;
    }

    /**
     * Operation selectConnectProviderWithHttpInfo
     *
     * Bind a picker session to a provider
     *
     * @param  string $session_id The picker session ID returned by &#x60;createConnectSession&#x60;. (required)
     * @param  \Repull\Model\SelectConnectProviderRequest $select_connect_provider_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['selectConnectProvider'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\SelectProviderResponse, HTTP status code, HTTP response headers (array of strings)
     */
    public function selectConnectProviderWithHttpInfo(
        string $session_id,
        \Repull\Model\SelectConnectProviderRequest $select_connect_provider_request,
        string $contentType = self::contentTypes['selectConnectProvider'][0]
    ): array
    {
        $request = $this->selectConnectProviderRequest($session_id, $select_connect_provider_request, $contentType);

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
                        '\Repull\Model\SelectProviderResponse',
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
                '\Repull\Model\SelectProviderResponse',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\SelectProviderResponse',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation selectConnectProviderAsync
     *
     * Bind a picker session to a provider
     *
     * @param  string $session_id The picker session ID returned by &#x60;createConnectSession&#x60;. (required)
     * @param  \Repull\Model\SelectConnectProviderRequest $select_connect_provider_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['selectConnectProvider'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function selectConnectProviderAsync(
        string $session_id,
        \Repull\Model\SelectConnectProviderRequest $select_connect_provider_request,
        string $contentType = self::contentTypes['selectConnectProvider'][0]
    ): PromiseInterface
    {
        return $this->selectConnectProviderAsyncWithHttpInfo($session_id, $select_connect_provider_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation selectConnectProviderAsyncWithHttpInfo
     *
     * Bind a picker session to a provider
     *
     * @param  string $session_id The picker session ID returned by &#x60;createConnectSession&#x60;. (required)
     * @param  \Repull\Model\SelectConnectProviderRequest $select_connect_provider_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['selectConnectProvider'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function selectConnectProviderAsyncWithHttpInfo(
        string $session_id,
        \Repull\Model\SelectConnectProviderRequest $select_connect_provider_request,
        string $contentType = self::contentTypes['selectConnectProvider'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\SelectProviderResponse';
        $request = $this->selectConnectProviderRequest($session_id, $select_connect_provider_request, $contentType);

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
     * Create request for operation 'selectConnectProvider'
     *
     * @param  string $session_id The picker session ID returned by &#x60;createConnectSession&#x60;. (required)
     * @param  \Repull\Model\SelectConnectProviderRequest $select_connect_provider_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['selectConnectProvider'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function selectConnectProviderRequest(
        string $session_id,
        \Repull\Model\SelectConnectProviderRequest $select_connect_provider_request,
        string $contentType = self::contentTypes['selectConnectProvider'][0]
    ): Request
    {

        // verify the required parameter 'session_id' is set
        if ($session_id === null || (is_array($session_id) && count($session_id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $session_id when calling selectConnectProvider'
            );
        }

        // verify the required parameter 'select_connect_provider_request' is set
        if ($select_connect_provider_request === null || (is_array($select_connect_provider_request) && count($select_connect_provider_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $select_connect_provider_request when calling selectConnectProvider'
            );
        }


        $resourcePath = '/v1/connect/sessions/{sessionId}/select-provider';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;



        // path params
        if ($session_id !== null) {
            $resourcePath = str_replace(
                '{sessionId}',
                ObjectSerializer::toPathValue($session_id),
                $resourcePath
            );
        }


        $headers = $this->headerSelector->selectHeaders(
            ['application/json', ],
            $contentType,
            $multipart
        );

        // for model (json/xml)
        if (isset($select_connect_provider_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($select_connect_provider_request));
            } else {
                $httpBody = $select_connect_provider_request;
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
     * Operation startBookingExtranetLogin
     *
     * Sign in with a Booking.com Extranet user
     *
     * @param  \Repull\Model\StartBookingExtranetLoginRequest $start_booking_extranet_login_request start_booking_extranet_login_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['startBookingExtranetLogin'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\StartBookingExtranetLogin200Response
     */
    public function startBookingExtranetLogin(
        \Repull\Model\StartBookingExtranetLoginRequest $start_booking_extranet_login_request,
        string $contentType = self::contentTypes['startBookingExtranetLogin'][0]
    ): \Repull\Model\StartBookingExtranetLogin200Response
    {
        list($response) = $this->startBookingExtranetLoginWithHttpInfo($start_booking_extranet_login_request, $contentType);
        return $response;
    }

    /**
     * Operation startBookingExtranetLoginWithHttpInfo
     *
     * Sign in with a Booking.com Extranet user
     *
     * @param  \Repull\Model\StartBookingExtranetLoginRequest $start_booking_extranet_login_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['startBookingExtranetLogin'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\StartBookingExtranetLogin200Response, HTTP status code, HTTP response headers (array of strings)
     */
    public function startBookingExtranetLoginWithHttpInfo(
        \Repull\Model\StartBookingExtranetLoginRequest $start_booking_extranet_login_request,
        string $contentType = self::contentTypes['startBookingExtranetLogin'][0]
    ): array
    {
        $request = $this->startBookingExtranetLoginRequest($start_booking_extranet_login_request, $contentType);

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
                        '\Repull\Model\StartBookingExtranetLogin200Response',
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
                '\Repull\Model\StartBookingExtranetLogin200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\StartBookingExtranetLogin200Response',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation startBookingExtranetLoginAsync
     *
     * Sign in with a Booking.com Extranet user
     *
     * @param  \Repull\Model\StartBookingExtranetLoginRequest $start_booking_extranet_login_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['startBookingExtranetLogin'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function startBookingExtranetLoginAsync(
        \Repull\Model\StartBookingExtranetLoginRequest $start_booking_extranet_login_request,
        string $contentType = self::contentTypes['startBookingExtranetLogin'][0]
    ): PromiseInterface
    {
        return $this->startBookingExtranetLoginAsyncWithHttpInfo($start_booking_extranet_login_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation startBookingExtranetLoginAsyncWithHttpInfo
     *
     * Sign in with a Booking.com Extranet user
     *
     * @param  \Repull\Model\StartBookingExtranetLoginRequest $start_booking_extranet_login_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['startBookingExtranetLogin'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function startBookingExtranetLoginAsyncWithHttpInfo(
        \Repull\Model\StartBookingExtranetLoginRequest $start_booking_extranet_login_request,
        string $contentType = self::contentTypes['startBookingExtranetLogin'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\StartBookingExtranetLogin200Response';
        $request = $this->startBookingExtranetLoginRequest($start_booking_extranet_login_request, $contentType);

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
     * Create request for operation 'startBookingExtranetLogin'
     *
     * @param  \Repull\Model\StartBookingExtranetLoginRequest $start_booking_extranet_login_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['startBookingExtranetLogin'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function startBookingExtranetLoginRequest(
        \Repull\Model\StartBookingExtranetLoginRequest $start_booking_extranet_login_request,
        string $contentType = self::contentTypes['startBookingExtranetLogin'][0]
    ): Request
    {

        // verify the required parameter 'start_booking_extranet_login_request' is set
        if ($start_booking_extranet_login_request === null || (is_array($start_booking_extranet_login_request) && count($start_booking_extranet_login_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $start_booking_extranet_login_request when calling startBookingExtranetLogin'
            );
        }


        $resourcePath = '/v1/connect/booking-extranet-login/session';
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
        if (isset($start_booking_extranet_login_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($start_booking_extranet_login_request));
            } else {
                $httpBody = $start_booking_extranet_login_request;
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
     * Operation startExpediaLogin
     *
     * Sign in with an Expedia Partner Central login
     *
     * @param  \Repull\Model\StartExpediaLoginRequest $start_expedia_login_request start_expedia_login_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['startExpediaLogin'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\StartExpediaLogin201Response
     */
    public function startExpediaLogin(
        \Repull\Model\StartExpediaLoginRequest $start_expedia_login_request,
        string $contentType = self::contentTypes['startExpediaLogin'][0]
    ): \Repull\Model\StartExpediaLogin201Response
    {
        list($response) = $this->startExpediaLoginWithHttpInfo($start_expedia_login_request, $contentType);
        return $response;
    }

    /**
     * Operation startExpediaLoginWithHttpInfo
     *
     * Sign in with an Expedia Partner Central login
     *
     * @param  \Repull\Model\StartExpediaLoginRequest $start_expedia_login_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['startExpediaLogin'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\StartExpediaLogin201Response, HTTP status code, HTTP response headers (array of strings)
     */
    public function startExpediaLoginWithHttpInfo(
        \Repull\Model\StartExpediaLoginRequest $start_expedia_login_request,
        string $contentType = self::contentTypes['startExpediaLogin'][0]
    ): array
    {
        $request = $this->startExpediaLoginRequest($start_expedia_login_request, $contentType);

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
                        '\Repull\Model\StartExpediaLogin201Response',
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
                '\Repull\Model\StartExpediaLogin201Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 201:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\StartExpediaLogin201Response',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation startExpediaLoginAsync
     *
     * Sign in with an Expedia Partner Central login
     *
     * @param  \Repull\Model\StartExpediaLoginRequest $start_expedia_login_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['startExpediaLogin'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function startExpediaLoginAsync(
        \Repull\Model\StartExpediaLoginRequest $start_expedia_login_request,
        string $contentType = self::contentTypes['startExpediaLogin'][0]
    ): PromiseInterface
    {
        return $this->startExpediaLoginAsyncWithHttpInfo($start_expedia_login_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation startExpediaLoginAsyncWithHttpInfo
     *
     * Sign in with an Expedia Partner Central login
     *
     * @param  \Repull\Model\StartExpediaLoginRequest $start_expedia_login_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['startExpediaLogin'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function startExpediaLoginAsyncWithHttpInfo(
        \Repull\Model\StartExpediaLoginRequest $start_expedia_login_request,
        string $contentType = self::contentTypes['startExpediaLogin'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\StartExpediaLogin201Response';
        $request = $this->startExpediaLoginRequest($start_expedia_login_request, $contentType);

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
     * Create request for operation 'startExpediaLogin'
     *
     * @param  \Repull\Model\StartExpediaLoginRequest $start_expedia_login_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['startExpediaLogin'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function startExpediaLoginRequest(
        \Repull\Model\StartExpediaLoginRequest $start_expedia_login_request,
        string $contentType = self::contentTypes['startExpediaLogin'][0]
    ): Request
    {

        // verify the required parameter 'start_expedia_login_request' is set
        if ($start_expedia_login_request === null || (is_array($start_expedia_login_request) && count($start_expedia_login_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $start_expedia_login_request when calling startExpediaLogin'
            );
        }


        $resourcePath = '/v1/connect/expedia-login/session';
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
        if (isset($start_expedia_login_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($start_expedia_login_request));
            } else {
                $httpBody = $start_expedia_login_request;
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
     * Operation submitBeds24Credentials
     *
     * Submit Beds24 credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitBeds24CredentialsRequest $submit_beds24_credentials_request submit_beds24_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitBeds24Credentials'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\SubmitBeds24Credentials200Response|\Repull\Model\Error
     */
    public function submitBeds24Credentials(
        \Repull\Model\SubmitBeds24CredentialsRequest $submit_beds24_credentials_request,
        string $contentType = self::contentTypes['submitBeds24Credentials'][0]
    ): \Repull\Model\SubmitBeds24Credentials200Response|\Repull\Model\Error
    {
        list($response) = $this->submitBeds24CredentialsWithHttpInfo($submit_beds24_credentials_request, $contentType);
        return $response;
    }

    /**
     * Operation submitBeds24CredentialsWithHttpInfo
     *
     * Submit Beds24 credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitBeds24CredentialsRequest $submit_beds24_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitBeds24Credentials'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\SubmitBeds24Credentials200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function submitBeds24CredentialsWithHttpInfo(
        \Repull\Model\SubmitBeds24CredentialsRequest $submit_beds24_credentials_request,
        string $contentType = self::contentTypes['submitBeds24Credentials'][0]
    ): array
    {
        $request = $this->submitBeds24CredentialsRequest($submit_beds24_credentials_request, $contentType);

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
                        '\Repull\Model\SubmitBeds24Credentials200Response',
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
                '\Repull\Model\SubmitBeds24Credentials200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\SubmitBeds24Credentials200Response',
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
     * Operation submitBeds24CredentialsAsync
     *
     * Submit Beds24 credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitBeds24CredentialsRequest $submit_beds24_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitBeds24Credentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function submitBeds24CredentialsAsync(
        \Repull\Model\SubmitBeds24CredentialsRequest $submit_beds24_credentials_request,
        string $contentType = self::contentTypes['submitBeds24Credentials'][0]
    ): PromiseInterface
    {
        return $this->submitBeds24CredentialsAsyncWithHttpInfo($submit_beds24_credentials_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation submitBeds24CredentialsAsyncWithHttpInfo
     *
     * Submit Beds24 credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitBeds24CredentialsRequest $submit_beds24_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitBeds24Credentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function submitBeds24CredentialsAsyncWithHttpInfo(
        \Repull\Model\SubmitBeds24CredentialsRequest $submit_beds24_credentials_request,
        string $contentType = self::contentTypes['submitBeds24Credentials'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\SubmitBeds24Credentials200Response';
        $request = $this->submitBeds24CredentialsRequest($submit_beds24_credentials_request, $contentType);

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
     * Create request for operation 'submitBeds24Credentials'
     *
     * @param  \Repull\Model\SubmitBeds24CredentialsRequest $submit_beds24_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitBeds24Credentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function submitBeds24CredentialsRequest(
        \Repull\Model\SubmitBeds24CredentialsRequest $submit_beds24_credentials_request,
        string $contentType = self::contentTypes['submitBeds24Credentials'][0]
    ): Request
    {

        // verify the required parameter 'submit_beds24_credentials_request' is set
        if ($submit_beds24_credentials_request === null || (is_array($submit_beds24_credentials_request) && count($submit_beds24_credentials_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $submit_beds24_credentials_request when calling submitBeds24Credentials'
            );
        }


        $resourcePath = '/v1/connect/beds24/credentials';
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
        if (isset($submit_beds24_credentials_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($submit_beds24_credentials_request));
            } else {
                $httpBody = $submit_beds24_credentials_request;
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
     * Operation submitBookingsyncCredentials
     *
     * Submit BookingSync credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitBookingsyncCredentialsRequest $submit_bookingsync_credentials_request submit_bookingsync_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitBookingsyncCredentials'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\SubmitBeds24Credentials200Response|\Repull\Model\Error
     */
    public function submitBookingsyncCredentials(
        \Repull\Model\SubmitBookingsyncCredentialsRequest $submit_bookingsync_credentials_request,
        string $contentType = self::contentTypes['submitBookingsyncCredentials'][0]
    ): \Repull\Model\SubmitBeds24Credentials200Response|\Repull\Model\Error
    {
        list($response) = $this->submitBookingsyncCredentialsWithHttpInfo($submit_bookingsync_credentials_request, $contentType);
        return $response;
    }

    /**
     * Operation submitBookingsyncCredentialsWithHttpInfo
     *
     * Submit BookingSync credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitBookingsyncCredentialsRequest $submit_bookingsync_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitBookingsyncCredentials'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\SubmitBeds24Credentials200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function submitBookingsyncCredentialsWithHttpInfo(
        \Repull\Model\SubmitBookingsyncCredentialsRequest $submit_bookingsync_credentials_request,
        string $contentType = self::contentTypes['submitBookingsyncCredentials'][0]
    ): array
    {
        $request = $this->submitBookingsyncCredentialsRequest($submit_bookingsync_credentials_request, $contentType);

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
                        '\Repull\Model\SubmitBeds24Credentials200Response',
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
                '\Repull\Model\SubmitBeds24Credentials200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\SubmitBeds24Credentials200Response',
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
     * Operation submitBookingsyncCredentialsAsync
     *
     * Submit BookingSync credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitBookingsyncCredentialsRequest $submit_bookingsync_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitBookingsyncCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function submitBookingsyncCredentialsAsync(
        \Repull\Model\SubmitBookingsyncCredentialsRequest $submit_bookingsync_credentials_request,
        string $contentType = self::contentTypes['submitBookingsyncCredentials'][0]
    ): PromiseInterface
    {
        return $this->submitBookingsyncCredentialsAsyncWithHttpInfo($submit_bookingsync_credentials_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation submitBookingsyncCredentialsAsyncWithHttpInfo
     *
     * Submit BookingSync credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitBookingsyncCredentialsRequest $submit_bookingsync_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitBookingsyncCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function submitBookingsyncCredentialsAsyncWithHttpInfo(
        \Repull\Model\SubmitBookingsyncCredentialsRequest $submit_bookingsync_credentials_request,
        string $contentType = self::contentTypes['submitBookingsyncCredentials'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\SubmitBeds24Credentials200Response';
        $request = $this->submitBookingsyncCredentialsRequest($submit_bookingsync_credentials_request, $contentType);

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
     * Create request for operation 'submitBookingsyncCredentials'
     *
     * @param  \Repull\Model\SubmitBookingsyncCredentialsRequest $submit_bookingsync_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitBookingsyncCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function submitBookingsyncCredentialsRequest(
        \Repull\Model\SubmitBookingsyncCredentialsRequest $submit_bookingsync_credentials_request,
        string $contentType = self::contentTypes['submitBookingsyncCredentials'][0]
    ): Request
    {

        // verify the required parameter 'submit_bookingsync_credentials_request' is set
        if ($submit_bookingsync_credentials_request === null || (is_array($submit_bookingsync_credentials_request) && count($submit_bookingsync_credentials_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $submit_bookingsync_credentials_request when calling submitBookingsyncCredentials'
            );
        }


        $resourcePath = '/v1/connect/bookingsync/credentials';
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
        if (isset($submit_bookingsync_credentials_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($submit_bookingsync_credentials_request));
            } else {
                $httpBody = $submit_bookingsync_credentials_request;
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
     * Operation submitCiirusCredentials
     *
     * Submit CiiRUS credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitCiirusCredentialsRequest $submit_ciirus_credentials_request submit_ciirus_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitCiirusCredentials'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\SubmitCiirusCredentials200Response|\Repull\Model\Error
     */
    public function submitCiirusCredentials(
        \Repull\Model\SubmitCiirusCredentialsRequest $submit_ciirus_credentials_request,
        string $contentType = self::contentTypes['submitCiirusCredentials'][0]
    ): \Repull\Model\SubmitCiirusCredentials200Response|\Repull\Model\Error
    {
        list($response) = $this->submitCiirusCredentialsWithHttpInfo($submit_ciirus_credentials_request, $contentType);
        return $response;
    }

    /**
     * Operation submitCiirusCredentialsWithHttpInfo
     *
     * Submit CiiRUS credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitCiirusCredentialsRequest $submit_ciirus_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitCiirusCredentials'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\SubmitCiirusCredentials200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function submitCiirusCredentialsWithHttpInfo(
        \Repull\Model\SubmitCiirusCredentialsRequest $submit_ciirus_credentials_request,
        string $contentType = self::contentTypes['submitCiirusCredentials'][0]
    ): array
    {
        $request = $this->submitCiirusCredentialsRequest($submit_ciirus_credentials_request, $contentType);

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
                        '\Repull\Model\SubmitCiirusCredentials200Response',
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
                '\Repull\Model\SubmitCiirusCredentials200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\SubmitCiirusCredentials200Response',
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
     * Operation submitCiirusCredentialsAsync
     *
     * Submit CiiRUS credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitCiirusCredentialsRequest $submit_ciirus_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitCiirusCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function submitCiirusCredentialsAsync(
        \Repull\Model\SubmitCiirusCredentialsRequest $submit_ciirus_credentials_request,
        string $contentType = self::contentTypes['submitCiirusCredentials'][0]
    ): PromiseInterface
    {
        return $this->submitCiirusCredentialsAsyncWithHttpInfo($submit_ciirus_credentials_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation submitCiirusCredentialsAsyncWithHttpInfo
     *
     * Submit CiiRUS credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitCiirusCredentialsRequest $submit_ciirus_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitCiirusCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function submitCiirusCredentialsAsyncWithHttpInfo(
        \Repull\Model\SubmitCiirusCredentialsRequest $submit_ciirus_credentials_request,
        string $contentType = self::contentTypes['submitCiirusCredentials'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\SubmitCiirusCredentials200Response';
        $request = $this->submitCiirusCredentialsRequest($submit_ciirus_credentials_request, $contentType);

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
     * Create request for operation 'submitCiirusCredentials'
     *
     * @param  \Repull\Model\SubmitCiirusCredentialsRequest $submit_ciirus_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitCiirusCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function submitCiirusCredentialsRequest(
        \Repull\Model\SubmitCiirusCredentialsRequest $submit_ciirus_credentials_request,
        string $contentType = self::contentTypes['submitCiirusCredentials'][0]
    ): Request
    {

        // verify the required parameter 'submit_ciirus_credentials_request' is set
        if ($submit_ciirus_credentials_request === null || (is_array($submit_ciirus_credentials_request) && count($submit_ciirus_credentials_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $submit_ciirus_credentials_request when calling submitCiirusCredentials'
            );
        }


        $resourcePath = '/v1/connect/ciirus/credentials';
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
        if (isset($submit_ciirus_credentials_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($submit_ciirus_credentials_request));
            } else {
                $httpBody = $submit_ciirus_credentials_request;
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
     * Operation submitCloudbedsCredentials
     *
     * Submit Cloudbeds credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitCloudbedsCredentialsRequest $submit_cloudbeds_credentials_request submit_cloudbeds_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitCloudbedsCredentials'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\SubmitCloudbedsCredentials200Response|\Repull\Model\Error
     */
    public function submitCloudbedsCredentials(
        \Repull\Model\SubmitCloudbedsCredentialsRequest $submit_cloudbeds_credentials_request,
        string $contentType = self::contentTypes['submitCloudbedsCredentials'][0]
    ): \Repull\Model\SubmitCloudbedsCredentials200Response|\Repull\Model\Error
    {
        list($response) = $this->submitCloudbedsCredentialsWithHttpInfo($submit_cloudbeds_credentials_request, $contentType);
        return $response;
    }

    /**
     * Operation submitCloudbedsCredentialsWithHttpInfo
     *
     * Submit Cloudbeds credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitCloudbedsCredentialsRequest $submit_cloudbeds_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitCloudbedsCredentials'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\SubmitCloudbedsCredentials200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function submitCloudbedsCredentialsWithHttpInfo(
        \Repull\Model\SubmitCloudbedsCredentialsRequest $submit_cloudbeds_credentials_request,
        string $contentType = self::contentTypes['submitCloudbedsCredentials'][0]
    ): array
    {
        $request = $this->submitCloudbedsCredentialsRequest($submit_cloudbeds_credentials_request, $contentType);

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
                        '\Repull\Model\SubmitCloudbedsCredentials200Response',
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
                '\Repull\Model\SubmitCloudbedsCredentials200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\SubmitCloudbedsCredentials200Response',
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
     * Operation submitCloudbedsCredentialsAsync
     *
     * Submit Cloudbeds credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitCloudbedsCredentialsRequest $submit_cloudbeds_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitCloudbedsCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function submitCloudbedsCredentialsAsync(
        \Repull\Model\SubmitCloudbedsCredentialsRequest $submit_cloudbeds_credentials_request,
        string $contentType = self::contentTypes['submitCloudbedsCredentials'][0]
    ): PromiseInterface
    {
        return $this->submitCloudbedsCredentialsAsyncWithHttpInfo($submit_cloudbeds_credentials_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation submitCloudbedsCredentialsAsyncWithHttpInfo
     *
     * Submit Cloudbeds credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitCloudbedsCredentialsRequest $submit_cloudbeds_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitCloudbedsCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function submitCloudbedsCredentialsAsyncWithHttpInfo(
        \Repull\Model\SubmitCloudbedsCredentialsRequest $submit_cloudbeds_credentials_request,
        string $contentType = self::contentTypes['submitCloudbedsCredentials'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\SubmitCloudbedsCredentials200Response';
        $request = $this->submitCloudbedsCredentialsRequest($submit_cloudbeds_credentials_request, $contentType);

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
     * Create request for operation 'submitCloudbedsCredentials'
     *
     * @param  \Repull\Model\SubmitCloudbedsCredentialsRequest $submit_cloudbeds_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitCloudbedsCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function submitCloudbedsCredentialsRequest(
        \Repull\Model\SubmitCloudbedsCredentialsRequest $submit_cloudbeds_credentials_request,
        string $contentType = self::contentTypes['submitCloudbedsCredentials'][0]
    ): Request
    {

        // verify the required parameter 'submit_cloudbeds_credentials_request' is set
        if ($submit_cloudbeds_credentials_request === null || (is_array($submit_cloudbeds_credentials_request) && count($submit_cloudbeds_credentials_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $submit_cloudbeds_credentials_request when calling submitCloudbedsCredentials'
            );
        }


        $resourcePath = '/v1/connect/cloudbeds/credentials';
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
        if (isset($submit_cloudbeds_credentials_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($submit_cloudbeds_credentials_request));
            } else {
                $httpBody = $submit_cloudbeds_credentials_request;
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
     * Operation submitExpediaLoginCode
     *
     * Submit the code Expedia sent
     *
     * @param  \Repull\Model\SubmitExpediaLoginCodeRequest $submit_expedia_login_code_request submit_expedia_login_code_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitExpediaLoginCode'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\UpdateListingPricingStrategy200Response
     */
    public function submitExpediaLoginCode(
        \Repull\Model\SubmitExpediaLoginCodeRequest $submit_expedia_login_code_request,
        string $contentType = self::contentTypes['submitExpediaLoginCode'][0]
    ): \Repull\Model\UpdateListingPricingStrategy200Response
    {
        list($response) = $this->submitExpediaLoginCodeWithHttpInfo($submit_expedia_login_code_request, $contentType);
        return $response;
    }

    /**
     * Operation submitExpediaLoginCodeWithHttpInfo
     *
     * Submit the code Expedia sent
     *
     * @param  \Repull\Model\SubmitExpediaLoginCodeRequest $submit_expedia_login_code_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitExpediaLoginCode'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\UpdateListingPricingStrategy200Response, HTTP status code, HTTP response headers (array of strings)
     */
    public function submitExpediaLoginCodeWithHttpInfo(
        \Repull\Model\SubmitExpediaLoginCodeRequest $submit_expedia_login_code_request,
        string $contentType = self::contentTypes['submitExpediaLoginCode'][0]
    ): array
    {
        $request = $this->submitExpediaLoginCodeRequest($submit_expedia_login_code_request, $contentType);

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
            }
        
            throw $e;
        }
    }

    /**
     * Operation submitExpediaLoginCodeAsync
     *
     * Submit the code Expedia sent
     *
     * @param  \Repull\Model\SubmitExpediaLoginCodeRequest $submit_expedia_login_code_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitExpediaLoginCode'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function submitExpediaLoginCodeAsync(
        \Repull\Model\SubmitExpediaLoginCodeRequest $submit_expedia_login_code_request,
        string $contentType = self::contentTypes['submitExpediaLoginCode'][0]
    ): PromiseInterface
    {
        return $this->submitExpediaLoginCodeAsyncWithHttpInfo($submit_expedia_login_code_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation submitExpediaLoginCodeAsyncWithHttpInfo
     *
     * Submit the code Expedia sent
     *
     * @param  \Repull\Model\SubmitExpediaLoginCodeRequest $submit_expedia_login_code_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitExpediaLoginCode'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function submitExpediaLoginCodeAsyncWithHttpInfo(
        \Repull\Model\SubmitExpediaLoginCodeRequest $submit_expedia_login_code_request,
        string $contentType = self::contentTypes['submitExpediaLoginCode'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\UpdateListingPricingStrategy200Response';
        $request = $this->submitExpediaLoginCodeRequest($submit_expedia_login_code_request, $contentType);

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
     * Create request for operation 'submitExpediaLoginCode'
     *
     * @param  \Repull\Model\SubmitExpediaLoginCodeRequest $submit_expedia_login_code_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitExpediaLoginCode'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function submitExpediaLoginCodeRequest(
        \Repull\Model\SubmitExpediaLoginCodeRequest $submit_expedia_login_code_request,
        string $contentType = self::contentTypes['submitExpediaLoginCode'][0]
    ): Request
    {

        // verify the required parameter 'submit_expedia_login_code_request' is set
        if ($submit_expedia_login_code_request === null || (is_array($submit_expedia_login_code_request) && count($submit_expedia_login_code_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $submit_expedia_login_code_request when calling submitExpediaLoginCode'
            );
        }


        $resourcePath = '/v1/connect/expedia-login/code';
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
        if (isset($submit_expedia_login_code_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($submit_expedia_login_code_request));
            } else {
                $httpBody = $submit_expedia_login_code_request;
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
     * Operation submitGuestyCredentials
     *
     * Submit Guesty credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitGuestyCredentialsRequest $submit_guesty_credentials_request submit_guesty_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitGuestyCredentials'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\SubmitBeds24Credentials200Response|\Repull\Model\Error
     */
    public function submitGuestyCredentials(
        \Repull\Model\SubmitGuestyCredentialsRequest $submit_guesty_credentials_request,
        string $contentType = self::contentTypes['submitGuestyCredentials'][0]
    ): \Repull\Model\SubmitBeds24Credentials200Response|\Repull\Model\Error
    {
        list($response) = $this->submitGuestyCredentialsWithHttpInfo($submit_guesty_credentials_request, $contentType);
        return $response;
    }

    /**
     * Operation submitGuestyCredentialsWithHttpInfo
     *
     * Submit Guesty credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitGuestyCredentialsRequest $submit_guesty_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitGuestyCredentials'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\SubmitBeds24Credentials200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function submitGuestyCredentialsWithHttpInfo(
        \Repull\Model\SubmitGuestyCredentialsRequest $submit_guesty_credentials_request,
        string $contentType = self::contentTypes['submitGuestyCredentials'][0]
    ): array
    {
        $request = $this->submitGuestyCredentialsRequest($submit_guesty_credentials_request, $contentType);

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
                        '\Repull\Model\SubmitBeds24Credentials200Response',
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
                '\Repull\Model\SubmitBeds24Credentials200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\SubmitBeds24Credentials200Response',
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
     * Operation submitGuestyCredentialsAsync
     *
     * Submit Guesty credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitGuestyCredentialsRequest $submit_guesty_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitGuestyCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function submitGuestyCredentialsAsync(
        \Repull\Model\SubmitGuestyCredentialsRequest $submit_guesty_credentials_request,
        string $contentType = self::contentTypes['submitGuestyCredentials'][0]
    ): PromiseInterface
    {
        return $this->submitGuestyCredentialsAsyncWithHttpInfo($submit_guesty_credentials_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation submitGuestyCredentialsAsyncWithHttpInfo
     *
     * Submit Guesty credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitGuestyCredentialsRequest $submit_guesty_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitGuestyCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function submitGuestyCredentialsAsyncWithHttpInfo(
        \Repull\Model\SubmitGuestyCredentialsRequest $submit_guesty_credentials_request,
        string $contentType = self::contentTypes['submitGuestyCredentials'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\SubmitBeds24Credentials200Response';
        $request = $this->submitGuestyCredentialsRequest($submit_guesty_credentials_request, $contentType);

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
     * Create request for operation 'submitGuestyCredentials'
     *
     * @param  \Repull\Model\SubmitGuestyCredentialsRequest $submit_guesty_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitGuestyCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function submitGuestyCredentialsRequest(
        \Repull\Model\SubmitGuestyCredentialsRequest $submit_guesty_credentials_request,
        string $contentType = self::contentTypes['submitGuestyCredentials'][0]
    ): Request
    {

        // verify the required parameter 'submit_guesty_credentials_request' is set
        if ($submit_guesty_credentials_request === null || (is_array($submit_guesty_credentials_request) && count($submit_guesty_credentials_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $submit_guesty_credentials_request when calling submitGuestyCredentials'
            );
        }


        $resourcePath = '/v1/connect/guesty/credentials';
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
        if (isset($submit_guesty_credentials_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($submit_guesty_credentials_request));
            } else {
                $httpBody = $submit_guesty_credentials_request;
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
     * Operation submitHospitableCredentials
     *
     * Submit Hospitable credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitHospitableCredentialsRequest $submit_hospitable_credentials_request submit_hospitable_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitHospitableCredentials'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\SubmitHospitableCredentials200Response|\Repull\Model\Error
     */
    public function submitHospitableCredentials(
        \Repull\Model\SubmitHospitableCredentialsRequest $submit_hospitable_credentials_request,
        string $contentType = self::contentTypes['submitHospitableCredentials'][0]
    ): \Repull\Model\SubmitHospitableCredentials200Response|\Repull\Model\Error
    {
        list($response) = $this->submitHospitableCredentialsWithHttpInfo($submit_hospitable_credentials_request, $contentType);
        return $response;
    }

    /**
     * Operation submitHospitableCredentialsWithHttpInfo
     *
     * Submit Hospitable credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitHospitableCredentialsRequest $submit_hospitable_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitHospitableCredentials'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\SubmitHospitableCredentials200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function submitHospitableCredentialsWithHttpInfo(
        \Repull\Model\SubmitHospitableCredentialsRequest $submit_hospitable_credentials_request,
        string $contentType = self::contentTypes['submitHospitableCredentials'][0]
    ): array
    {
        $request = $this->submitHospitableCredentialsRequest($submit_hospitable_credentials_request, $contentType);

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
                        '\Repull\Model\SubmitHospitableCredentials200Response',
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
                '\Repull\Model\SubmitHospitableCredentials200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\SubmitHospitableCredentials200Response',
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
     * Operation submitHospitableCredentialsAsync
     *
     * Submit Hospitable credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitHospitableCredentialsRequest $submit_hospitable_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitHospitableCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function submitHospitableCredentialsAsync(
        \Repull\Model\SubmitHospitableCredentialsRequest $submit_hospitable_credentials_request,
        string $contentType = self::contentTypes['submitHospitableCredentials'][0]
    ): PromiseInterface
    {
        return $this->submitHospitableCredentialsAsyncWithHttpInfo($submit_hospitable_credentials_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation submitHospitableCredentialsAsyncWithHttpInfo
     *
     * Submit Hospitable credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitHospitableCredentialsRequest $submit_hospitable_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitHospitableCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function submitHospitableCredentialsAsyncWithHttpInfo(
        \Repull\Model\SubmitHospitableCredentialsRequest $submit_hospitable_credentials_request,
        string $contentType = self::contentTypes['submitHospitableCredentials'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\SubmitHospitableCredentials200Response';
        $request = $this->submitHospitableCredentialsRequest($submit_hospitable_credentials_request, $contentType);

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
     * Create request for operation 'submitHospitableCredentials'
     *
     * @param  \Repull\Model\SubmitHospitableCredentialsRequest $submit_hospitable_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitHospitableCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function submitHospitableCredentialsRequest(
        \Repull\Model\SubmitHospitableCredentialsRequest $submit_hospitable_credentials_request,
        string $contentType = self::contentTypes['submitHospitableCredentials'][0]
    ): Request
    {

        // verify the required parameter 'submit_hospitable_credentials_request' is set
        if ($submit_hospitable_credentials_request === null || (is_array($submit_hospitable_credentials_request) && count($submit_hospitable_credentials_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $submit_hospitable_credentials_request when calling submitHospitableCredentials'
            );
        }


        $resourcePath = '/v1/connect/hospitable/credentials';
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
        if (isset($submit_hospitable_credentials_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($submit_hospitable_credentials_request));
            } else {
                $httpBody = $submit_hospitable_credentials_request;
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
     * Operation submitHostawayCredentials
     *
     * Submit Hostaway credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitHostawayCredentialsRequest $submit_hostaway_credentials_request submit_hostaway_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitHostawayCredentials'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\SubmitBeds24Credentials200Response|\Repull\Model\Error
     */
    public function submitHostawayCredentials(
        \Repull\Model\SubmitHostawayCredentialsRequest $submit_hostaway_credentials_request,
        string $contentType = self::contentTypes['submitHostawayCredentials'][0]
    ): \Repull\Model\SubmitBeds24Credentials200Response|\Repull\Model\Error
    {
        list($response) = $this->submitHostawayCredentialsWithHttpInfo($submit_hostaway_credentials_request, $contentType);
        return $response;
    }

    /**
     * Operation submitHostawayCredentialsWithHttpInfo
     *
     * Submit Hostaway credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitHostawayCredentialsRequest $submit_hostaway_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitHostawayCredentials'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\SubmitBeds24Credentials200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function submitHostawayCredentialsWithHttpInfo(
        \Repull\Model\SubmitHostawayCredentialsRequest $submit_hostaway_credentials_request,
        string $contentType = self::contentTypes['submitHostawayCredentials'][0]
    ): array
    {
        $request = $this->submitHostawayCredentialsRequest($submit_hostaway_credentials_request, $contentType);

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
                        '\Repull\Model\SubmitBeds24Credentials200Response',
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
                '\Repull\Model\SubmitBeds24Credentials200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\SubmitBeds24Credentials200Response',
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
     * Operation submitHostawayCredentialsAsync
     *
     * Submit Hostaway credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitHostawayCredentialsRequest $submit_hostaway_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitHostawayCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function submitHostawayCredentialsAsync(
        \Repull\Model\SubmitHostawayCredentialsRequest $submit_hostaway_credentials_request,
        string $contentType = self::contentTypes['submitHostawayCredentials'][0]
    ): PromiseInterface
    {
        return $this->submitHostawayCredentialsAsyncWithHttpInfo($submit_hostaway_credentials_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation submitHostawayCredentialsAsyncWithHttpInfo
     *
     * Submit Hostaway credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitHostawayCredentialsRequest $submit_hostaway_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitHostawayCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function submitHostawayCredentialsAsyncWithHttpInfo(
        \Repull\Model\SubmitHostawayCredentialsRequest $submit_hostaway_credentials_request,
        string $contentType = self::contentTypes['submitHostawayCredentials'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\SubmitBeds24Credentials200Response';
        $request = $this->submitHostawayCredentialsRequest($submit_hostaway_credentials_request, $contentType);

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
     * Create request for operation 'submitHostawayCredentials'
     *
     * @param  \Repull\Model\SubmitHostawayCredentialsRequest $submit_hostaway_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitHostawayCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function submitHostawayCredentialsRequest(
        \Repull\Model\SubmitHostawayCredentialsRequest $submit_hostaway_credentials_request,
        string $contentType = self::contentTypes['submitHostawayCredentials'][0]
    ): Request
    {

        // verify the required parameter 'submit_hostaway_credentials_request' is set
        if ($submit_hostaway_credentials_request === null || (is_array($submit_hostaway_credentials_request) && count($submit_hostaway_credentials_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $submit_hostaway_credentials_request when calling submitHostawayCredentials'
            );
        }


        $resourcePath = '/v1/connect/hostaway/credentials';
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
        if (isset($submit_hostaway_credentials_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($submit_hostaway_credentials_request));
            } else {
                $httpBody = $submit_hostaway_credentials_request;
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
     * Operation submitIgmsCredentials
     *
     * Submit iGMS credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitIgmsCredentialsRequest $submit_igms_credentials_request submit_igms_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitIgmsCredentials'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\SubmitBeds24Credentials200Response|\Repull\Model\Error
     */
    public function submitIgmsCredentials(
        \Repull\Model\SubmitIgmsCredentialsRequest $submit_igms_credentials_request,
        string $contentType = self::contentTypes['submitIgmsCredentials'][0]
    ): \Repull\Model\SubmitBeds24Credentials200Response|\Repull\Model\Error
    {
        list($response) = $this->submitIgmsCredentialsWithHttpInfo($submit_igms_credentials_request, $contentType);
        return $response;
    }

    /**
     * Operation submitIgmsCredentialsWithHttpInfo
     *
     * Submit iGMS credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitIgmsCredentialsRequest $submit_igms_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitIgmsCredentials'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\SubmitBeds24Credentials200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function submitIgmsCredentialsWithHttpInfo(
        \Repull\Model\SubmitIgmsCredentialsRequest $submit_igms_credentials_request,
        string $contentType = self::contentTypes['submitIgmsCredentials'][0]
    ): array
    {
        $request = $this->submitIgmsCredentialsRequest($submit_igms_credentials_request, $contentType);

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
                        '\Repull\Model\SubmitBeds24Credentials200Response',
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
                '\Repull\Model\SubmitBeds24Credentials200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\SubmitBeds24Credentials200Response',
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
     * Operation submitIgmsCredentialsAsync
     *
     * Submit iGMS credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitIgmsCredentialsRequest $submit_igms_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitIgmsCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function submitIgmsCredentialsAsync(
        \Repull\Model\SubmitIgmsCredentialsRequest $submit_igms_credentials_request,
        string $contentType = self::contentTypes['submitIgmsCredentials'][0]
    ): PromiseInterface
    {
        return $this->submitIgmsCredentialsAsyncWithHttpInfo($submit_igms_credentials_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation submitIgmsCredentialsAsyncWithHttpInfo
     *
     * Submit iGMS credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitIgmsCredentialsRequest $submit_igms_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitIgmsCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function submitIgmsCredentialsAsyncWithHttpInfo(
        \Repull\Model\SubmitIgmsCredentialsRequest $submit_igms_credentials_request,
        string $contentType = self::contentTypes['submitIgmsCredentials'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\SubmitBeds24Credentials200Response';
        $request = $this->submitIgmsCredentialsRequest($submit_igms_credentials_request, $contentType);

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
     * Create request for operation 'submitIgmsCredentials'
     *
     * @param  \Repull\Model\SubmitIgmsCredentialsRequest $submit_igms_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitIgmsCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function submitIgmsCredentialsRequest(
        \Repull\Model\SubmitIgmsCredentialsRequest $submit_igms_credentials_request,
        string $contentType = self::contentTypes['submitIgmsCredentials'][0]
    ): Request
    {

        // verify the required parameter 'submit_igms_credentials_request' is set
        if ($submit_igms_credentials_request === null || (is_array($submit_igms_credentials_request) && count($submit_igms_credentials_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $submit_igms_credentials_request when calling submitIgmsCredentials'
            );
        }


        $resourcePath = '/v1/connect/igms/credentials';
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
        if (isset($submit_igms_credentials_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($submit_igms_credentials_request));
            } else {
                $httpBody = $submit_igms_credentials_request;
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
     * Operation submitLodgifyCredentials
     *
     * Submit Lodgify credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitLodgifyCredentialsRequest $submit_lodgify_credentials_request submit_lodgify_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitLodgifyCredentials'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\SubmitBeds24Credentials200Response|\Repull\Model\Error
     */
    public function submitLodgifyCredentials(
        \Repull\Model\SubmitLodgifyCredentialsRequest $submit_lodgify_credentials_request,
        string $contentType = self::contentTypes['submitLodgifyCredentials'][0]
    ): \Repull\Model\SubmitBeds24Credentials200Response|\Repull\Model\Error
    {
        list($response) = $this->submitLodgifyCredentialsWithHttpInfo($submit_lodgify_credentials_request, $contentType);
        return $response;
    }

    /**
     * Operation submitLodgifyCredentialsWithHttpInfo
     *
     * Submit Lodgify credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitLodgifyCredentialsRequest $submit_lodgify_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitLodgifyCredentials'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\SubmitBeds24Credentials200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function submitLodgifyCredentialsWithHttpInfo(
        \Repull\Model\SubmitLodgifyCredentialsRequest $submit_lodgify_credentials_request,
        string $contentType = self::contentTypes['submitLodgifyCredentials'][0]
    ): array
    {
        $request = $this->submitLodgifyCredentialsRequest($submit_lodgify_credentials_request, $contentType);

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
                        '\Repull\Model\SubmitBeds24Credentials200Response',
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
                '\Repull\Model\SubmitBeds24Credentials200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\SubmitBeds24Credentials200Response',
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
     * Operation submitLodgifyCredentialsAsync
     *
     * Submit Lodgify credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitLodgifyCredentialsRequest $submit_lodgify_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitLodgifyCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function submitLodgifyCredentialsAsync(
        \Repull\Model\SubmitLodgifyCredentialsRequest $submit_lodgify_credentials_request,
        string $contentType = self::contentTypes['submitLodgifyCredentials'][0]
    ): PromiseInterface
    {
        return $this->submitLodgifyCredentialsAsyncWithHttpInfo($submit_lodgify_credentials_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation submitLodgifyCredentialsAsyncWithHttpInfo
     *
     * Submit Lodgify credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitLodgifyCredentialsRequest $submit_lodgify_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitLodgifyCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function submitLodgifyCredentialsAsyncWithHttpInfo(
        \Repull\Model\SubmitLodgifyCredentialsRequest $submit_lodgify_credentials_request,
        string $contentType = self::contentTypes['submitLodgifyCredentials'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\SubmitBeds24Credentials200Response';
        $request = $this->submitLodgifyCredentialsRequest($submit_lodgify_credentials_request, $contentType);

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
     * Create request for operation 'submitLodgifyCredentials'
     *
     * @param  \Repull\Model\SubmitLodgifyCredentialsRequest $submit_lodgify_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitLodgifyCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function submitLodgifyCredentialsRequest(
        \Repull\Model\SubmitLodgifyCredentialsRequest $submit_lodgify_credentials_request,
        string $contentType = self::contentTypes['submitLodgifyCredentials'][0]
    ): Request
    {

        // verify the required parameter 'submit_lodgify_credentials_request' is set
        if ($submit_lodgify_credentials_request === null || (is_array($submit_lodgify_credentials_request) && count($submit_lodgify_credentials_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $submit_lodgify_credentials_request when calling submitLodgifyCredentials'
            );
        }


        $resourcePath = '/v1/connect/lodgify/credentials';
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
        if (isset($submit_lodgify_credentials_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($submit_lodgify_credentials_request));
            } else {
                $httpBody = $submit_lodgify_credentials_request;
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
     * Operation submitMewsCredentials
     *
     * Submit Mews credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitMewsCredentialsRequest $submit_mews_credentials_request submit_mews_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitMewsCredentials'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\SubmitMewsCredentials200Response|\Repull\Model\Error
     */
    public function submitMewsCredentials(
        \Repull\Model\SubmitMewsCredentialsRequest $submit_mews_credentials_request,
        string $contentType = self::contentTypes['submitMewsCredentials'][0]
    ): \Repull\Model\SubmitMewsCredentials200Response|\Repull\Model\Error
    {
        list($response) = $this->submitMewsCredentialsWithHttpInfo($submit_mews_credentials_request, $contentType);
        return $response;
    }

    /**
     * Operation submitMewsCredentialsWithHttpInfo
     *
     * Submit Mews credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitMewsCredentialsRequest $submit_mews_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitMewsCredentials'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\SubmitMewsCredentials200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function submitMewsCredentialsWithHttpInfo(
        \Repull\Model\SubmitMewsCredentialsRequest $submit_mews_credentials_request,
        string $contentType = self::contentTypes['submitMewsCredentials'][0]
    ): array
    {
        $request = $this->submitMewsCredentialsRequest($submit_mews_credentials_request, $contentType);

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
                        '\Repull\Model\SubmitMewsCredentials200Response',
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
                '\Repull\Model\SubmitMewsCredentials200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\SubmitMewsCredentials200Response',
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
     * Operation submitMewsCredentialsAsync
     *
     * Submit Mews credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitMewsCredentialsRequest $submit_mews_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitMewsCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function submitMewsCredentialsAsync(
        \Repull\Model\SubmitMewsCredentialsRequest $submit_mews_credentials_request,
        string $contentType = self::contentTypes['submitMewsCredentials'][0]
    ): PromiseInterface
    {
        return $this->submitMewsCredentialsAsyncWithHttpInfo($submit_mews_credentials_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation submitMewsCredentialsAsyncWithHttpInfo
     *
     * Submit Mews credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitMewsCredentialsRequest $submit_mews_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitMewsCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function submitMewsCredentialsAsyncWithHttpInfo(
        \Repull\Model\SubmitMewsCredentialsRequest $submit_mews_credentials_request,
        string $contentType = self::contentTypes['submitMewsCredentials'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\SubmitMewsCredentials200Response';
        $request = $this->submitMewsCredentialsRequest($submit_mews_credentials_request, $contentType);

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
     * Create request for operation 'submitMewsCredentials'
     *
     * @param  \Repull\Model\SubmitMewsCredentialsRequest $submit_mews_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitMewsCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function submitMewsCredentialsRequest(
        \Repull\Model\SubmitMewsCredentialsRequest $submit_mews_credentials_request,
        string $contentType = self::contentTypes['submitMewsCredentials'][0]
    ): Request
    {

        // verify the required parameter 'submit_mews_credentials_request' is set
        if ($submit_mews_credentials_request === null || (is_array($submit_mews_credentials_request) && count($submit_mews_credentials_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $submit_mews_credentials_request when calling submitMewsCredentials'
            );
        }


        $resourcePath = '/v1/connect/mews/credentials';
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
        if (isset($submit_mews_credentials_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($submit_mews_credentials_request));
            } else {
                $httpBody = $submit_mews_credentials_request;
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
     * Operation submitOwnerrezCredentials
     *
     * Submit OwnerRez credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitOwnerrezCredentialsRequest $submit_ownerrez_credentials_request submit_ownerrez_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitOwnerrezCredentials'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\SubmitBeds24Credentials200Response|\Repull\Model\Error
     */
    public function submitOwnerrezCredentials(
        \Repull\Model\SubmitOwnerrezCredentialsRequest $submit_ownerrez_credentials_request,
        string $contentType = self::contentTypes['submitOwnerrezCredentials'][0]
    ): \Repull\Model\SubmitBeds24Credentials200Response|\Repull\Model\Error
    {
        list($response) = $this->submitOwnerrezCredentialsWithHttpInfo($submit_ownerrez_credentials_request, $contentType);
        return $response;
    }

    /**
     * Operation submitOwnerrezCredentialsWithHttpInfo
     *
     * Submit OwnerRez credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitOwnerrezCredentialsRequest $submit_ownerrez_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitOwnerrezCredentials'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\SubmitBeds24Credentials200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function submitOwnerrezCredentialsWithHttpInfo(
        \Repull\Model\SubmitOwnerrezCredentialsRequest $submit_ownerrez_credentials_request,
        string $contentType = self::contentTypes['submitOwnerrezCredentials'][0]
    ): array
    {
        $request = $this->submitOwnerrezCredentialsRequest($submit_ownerrez_credentials_request, $contentType);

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
                        '\Repull\Model\SubmitBeds24Credentials200Response',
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
                '\Repull\Model\SubmitBeds24Credentials200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\SubmitBeds24Credentials200Response',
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
     * Operation submitOwnerrezCredentialsAsync
     *
     * Submit OwnerRez credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitOwnerrezCredentialsRequest $submit_ownerrez_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitOwnerrezCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function submitOwnerrezCredentialsAsync(
        \Repull\Model\SubmitOwnerrezCredentialsRequest $submit_ownerrez_credentials_request,
        string $contentType = self::contentTypes['submitOwnerrezCredentials'][0]
    ): PromiseInterface
    {
        return $this->submitOwnerrezCredentialsAsyncWithHttpInfo($submit_ownerrez_credentials_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation submitOwnerrezCredentialsAsyncWithHttpInfo
     *
     * Submit OwnerRez credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitOwnerrezCredentialsRequest $submit_ownerrez_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitOwnerrezCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function submitOwnerrezCredentialsAsyncWithHttpInfo(
        \Repull\Model\SubmitOwnerrezCredentialsRequest $submit_ownerrez_credentials_request,
        string $contentType = self::contentTypes['submitOwnerrezCredentials'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\SubmitBeds24Credentials200Response';
        $request = $this->submitOwnerrezCredentialsRequest($submit_ownerrez_credentials_request, $contentType);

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
     * Create request for operation 'submitOwnerrezCredentials'
     *
     * @param  \Repull\Model\SubmitOwnerrezCredentialsRequest $submit_ownerrez_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitOwnerrezCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function submitOwnerrezCredentialsRequest(
        \Repull\Model\SubmitOwnerrezCredentialsRequest $submit_ownerrez_credentials_request,
        string $contentType = self::contentTypes['submitOwnerrezCredentials'][0]
    ): Request
    {

        // verify the required parameter 'submit_ownerrez_credentials_request' is set
        if ($submit_ownerrez_credentials_request === null || (is_array($submit_ownerrez_credentials_request) && count($submit_ownerrez_credentials_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $submit_ownerrez_credentials_request when calling submitOwnerrezCredentials'
            );
        }


        $resourcePath = '/v1/connect/ownerrez/credentials';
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
        if (isset($submit_ownerrez_credentials_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($submit_ownerrez_credentials_request));
            } else {
                $httpBody = $submit_ownerrez_credentials_request;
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
     * Operation submitSmoobuCredentials
     *
     * Submit Smoobu credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitSmoobuCredentialsRequest $submit_smoobu_credentials_request submit_smoobu_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitSmoobuCredentials'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\SubmitBeds24Credentials200Response|\Repull\Model\Error
     */
    public function submitSmoobuCredentials(
        \Repull\Model\SubmitSmoobuCredentialsRequest $submit_smoobu_credentials_request,
        string $contentType = self::contentTypes['submitSmoobuCredentials'][0]
    ): \Repull\Model\SubmitBeds24Credentials200Response|\Repull\Model\Error
    {
        list($response) = $this->submitSmoobuCredentialsWithHttpInfo($submit_smoobu_credentials_request, $contentType);
        return $response;
    }

    /**
     * Operation submitSmoobuCredentialsWithHttpInfo
     *
     * Submit Smoobu credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitSmoobuCredentialsRequest $submit_smoobu_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitSmoobuCredentials'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\SubmitBeds24Credentials200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function submitSmoobuCredentialsWithHttpInfo(
        \Repull\Model\SubmitSmoobuCredentialsRequest $submit_smoobu_credentials_request,
        string $contentType = self::contentTypes['submitSmoobuCredentials'][0]
    ): array
    {
        $request = $this->submitSmoobuCredentialsRequest($submit_smoobu_credentials_request, $contentType);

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
                        '\Repull\Model\SubmitBeds24Credentials200Response',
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
                '\Repull\Model\SubmitBeds24Credentials200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\SubmitBeds24Credentials200Response',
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
     * Operation submitSmoobuCredentialsAsync
     *
     * Submit Smoobu credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitSmoobuCredentialsRequest $submit_smoobu_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitSmoobuCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function submitSmoobuCredentialsAsync(
        \Repull\Model\SubmitSmoobuCredentialsRequest $submit_smoobu_credentials_request,
        string $contentType = self::contentTypes['submitSmoobuCredentials'][0]
    ): PromiseInterface
    {
        return $this->submitSmoobuCredentialsAsyncWithHttpInfo($submit_smoobu_credentials_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation submitSmoobuCredentialsAsyncWithHttpInfo
     *
     * Submit Smoobu credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitSmoobuCredentialsRequest $submit_smoobu_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitSmoobuCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function submitSmoobuCredentialsAsyncWithHttpInfo(
        \Repull\Model\SubmitSmoobuCredentialsRequest $submit_smoobu_credentials_request,
        string $contentType = self::contentTypes['submitSmoobuCredentials'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\SubmitBeds24Credentials200Response';
        $request = $this->submitSmoobuCredentialsRequest($submit_smoobu_credentials_request, $contentType);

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
     * Create request for operation 'submitSmoobuCredentials'
     *
     * @param  \Repull\Model\SubmitSmoobuCredentialsRequest $submit_smoobu_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitSmoobuCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function submitSmoobuCredentialsRequest(
        \Repull\Model\SubmitSmoobuCredentialsRequest $submit_smoobu_credentials_request,
        string $contentType = self::contentTypes['submitSmoobuCredentials'][0]
    ): Request
    {

        // verify the required parameter 'submit_smoobu_credentials_request' is set
        if ($submit_smoobu_credentials_request === null || (is_array($submit_smoobu_credentials_request) && count($submit_smoobu_credentials_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $submit_smoobu_credentials_request when calling submitSmoobuCredentials'
            );
        }


        $resourcePath = '/v1/connect/smoobu/credentials';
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
        if (isset($submit_smoobu_credentials_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($submit_smoobu_credentials_request));
            } else {
                $httpBody = $submit_smoobu_credentials_request;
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
     * Operation submitStreamlineCredentials
     *
     * Submit Streamline VRS credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitStreamlineCredentialsRequest $submit_streamline_credentials_request submit_streamline_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitStreamlineCredentials'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\SubmitStreamlineCredentials200Response|\Repull\Model\Error
     */
    public function submitStreamlineCredentials(
        \Repull\Model\SubmitStreamlineCredentialsRequest $submit_streamline_credentials_request,
        string $contentType = self::contentTypes['submitStreamlineCredentials'][0]
    ): \Repull\Model\SubmitStreamlineCredentials200Response|\Repull\Model\Error
    {
        list($response) = $this->submitStreamlineCredentialsWithHttpInfo($submit_streamline_credentials_request, $contentType);
        return $response;
    }

    /**
     * Operation submitStreamlineCredentialsWithHttpInfo
     *
     * Submit Streamline VRS credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitStreamlineCredentialsRequest $submit_streamline_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitStreamlineCredentials'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\SubmitStreamlineCredentials200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function submitStreamlineCredentialsWithHttpInfo(
        \Repull\Model\SubmitStreamlineCredentialsRequest $submit_streamline_credentials_request,
        string $contentType = self::contentTypes['submitStreamlineCredentials'][0]
    ): array
    {
        $request = $this->submitStreamlineCredentialsRequest($submit_streamline_credentials_request, $contentType);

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
                        '\Repull\Model\SubmitStreamlineCredentials200Response',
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
                case 503:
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
                '\Repull\Model\SubmitStreamlineCredentials200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\SubmitStreamlineCredentials200Response',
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
                case 503:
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
     * Operation submitStreamlineCredentialsAsync
     *
     * Submit Streamline VRS credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitStreamlineCredentialsRequest $submit_streamline_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitStreamlineCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function submitStreamlineCredentialsAsync(
        \Repull\Model\SubmitStreamlineCredentialsRequest $submit_streamline_credentials_request,
        string $contentType = self::contentTypes['submitStreamlineCredentials'][0]
    ): PromiseInterface
    {
        return $this->submitStreamlineCredentialsAsyncWithHttpInfo($submit_streamline_credentials_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation submitStreamlineCredentialsAsyncWithHttpInfo
     *
     * Submit Streamline VRS credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitStreamlineCredentialsRequest $submit_streamline_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitStreamlineCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function submitStreamlineCredentialsAsyncWithHttpInfo(
        \Repull\Model\SubmitStreamlineCredentialsRequest $submit_streamline_credentials_request,
        string $contentType = self::contentTypes['submitStreamlineCredentials'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\SubmitStreamlineCredentials200Response';
        $request = $this->submitStreamlineCredentialsRequest($submit_streamline_credentials_request, $contentType);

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
     * Create request for operation 'submitStreamlineCredentials'
     *
     * @param  \Repull\Model\SubmitStreamlineCredentialsRequest $submit_streamline_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitStreamlineCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function submitStreamlineCredentialsRequest(
        \Repull\Model\SubmitStreamlineCredentialsRequest $submit_streamline_credentials_request,
        string $contentType = self::contentTypes['submitStreamlineCredentials'][0]
    ): Request
    {

        // verify the required parameter 'submit_streamline_credentials_request' is set
        if ($submit_streamline_credentials_request === null || (is_array($submit_streamline_credentials_request) && count($submit_streamline_credentials_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $submit_streamline_credentials_request when calling submitStreamlineCredentials'
            );
        }


        $resourcePath = '/v1/connect/streamline/credentials';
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
        if (isset($submit_streamline_credentials_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($submit_streamline_credentials_request));
            } else {
                $httpBody = $submit_streamline_credentials_request;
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
     * Operation submitTrackCredentials
     *
     * Submit Track credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitTrackCredentialsRequest $submit_track_credentials_request submit_track_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitTrackCredentials'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\SubmitTrackCredentials200Response|\Repull\Model\Error
     */
    public function submitTrackCredentials(
        \Repull\Model\SubmitTrackCredentialsRequest $submit_track_credentials_request,
        string $contentType = self::contentTypes['submitTrackCredentials'][0]
    ): \Repull\Model\SubmitTrackCredentials200Response|\Repull\Model\Error
    {
        list($response) = $this->submitTrackCredentialsWithHttpInfo($submit_track_credentials_request, $contentType);
        return $response;
    }

    /**
     * Operation submitTrackCredentialsWithHttpInfo
     *
     * Submit Track credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitTrackCredentialsRequest $submit_track_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitTrackCredentials'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\SubmitTrackCredentials200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function submitTrackCredentialsWithHttpInfo(
        \Repull\Model\SubmitTrackCredentialsRequest $submit_track_credentials_request,
        string $contentType = self::contentTypes['submitTrackCredentials'][0]
    ): array
    {
        $request = $this->submitTrackCredentialsRequest($submit_track_credentials_request, $contentType);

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
                        '\Repull\Model\SubmitTrackCredentials200Response',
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
                '\Repull\Model\SubmitTrackCredentials200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\SubmitTrackCredentials200Response',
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
     * Operation submitTrackCredentialsAsync
     *
     * Submit Track credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitTrackCredentialsRequest $submit_track_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitTrackCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function submitTrackCredentialsAsync(
        \Repull\Model\SubmitTrackCredentialsRequest $submit_track_credentials_request,
        string $contentType = self::contentTypes['submitTrackCredentials'][0]
    ): PromiseInterface
    {
        return $this->submitTrackCredentialsAsyncWithHttpInfo($submit_track_credentials_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation submitTrackCredentialsAsyncWithHttpInfo
     *
     * Submit Track credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitTrackCredentialsRequest $submit_track_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitTrackCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function submitTrackCredentialsAsyncWithHttpInfo(
        \Repull\Model\SubmitTrackCredentialsRequest $submit_track_credentials_request,
        string $contentType = self::contentTypes['submitTrackCredentials'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\SubmitTrackCredentials200Response';
        $request = $this->submitTrackCredentialsRequest($submit_track_credentials_request, $contentType);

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
     * Create request for operation 'submitTrackCredentials'
     *
     * @param  \Repull\Model\SubmitTrackCredentialsRequest $submit_track_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitTrackCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function submitTrackCredentialsRequest(
        \Repull\Model\SubmitTrackCredentialsRequest $submit_track_credentials_request,
        string $contentType = self::contentTypes['submitTrackCredentials'][0]
    ): Request
    {

        // verify the required parameter 'submit_track_credentials_request' is set
        if ($submit_track_credentials_request === null || (is_array($submit_track_credentials_request) && count($submit_track_credentials_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $submit_track_credentials_request when calling submitTrackCredentials'
            );
        }


        $resourcePath = '/v1/connect/track/credentials';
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
        if (isset($submit_track_credentials_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($submit_track_credentials_request));
            } else {
                $httpBody = $submit_track_credentials_request;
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
     * Operation submitVrboCredentials
     *
     * Submit Vrbo credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitVrboCredentialsRequest $submit_vrbo_credentials_request submit_vrbo_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitVrboCredentials'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\SubmitBeds24Credentials200Response|\Repull\Model\Error
     */
    public function submitVrboCredentials(
        \Repull\Model\SubmitVrboCredentialsRequest $submit_vrbo_credentials_request,
        string $contentType = self::contentTypes['submitVrboCredentials'][0]
    ): \Repull\Model\SubmitBeds24Credentials200Response|\Repull\Model\Error
    {
        list($response) = $this->submitVrboCredentialsWithHttpInfo($submit_vrbo_credentials_request, $contentType);
        return $response;
    }

    /**
     * Operation submitVrboCredentialsWithHttpInfo
     *
     * Submit Vrbo credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitVrboCredentialsRequest $submit_vrbo_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitVrboCredentials'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\SubmitBeds24Credentials200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function submitVrboCredentialsWithHttpInfo(
        \Repull\Model\SubmitVrboCredentialsRequest $submit_vrbo_credentials_request,
        string $contentType = self::contentTypes['submitVrboCredentials'][0]
    ): array
    {
        $request = $this->submitVrboCredentialsRequest($submit_vrbo_credentials_request, $contentType);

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
                        '\Repull\Model\SubmitBeds24Credentials200Response',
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
                '\Repull\Model\SubmitBeds24Credentials200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\SubmitBeds24Credentials200Response',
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
     * Operation submitVrboCredentialsAsync
     *
     * Submit Vrbo credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitVrboCredentialsRequest $submit_vrbo_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitVrboCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function submitVrboCredentialsAsync(
        \Repull\Model\SubmitVrboCredentialsRequest $submit_vrbo_credentials_request,
        string $contentType = self::contentTypes['submitVrboCredentials'][0]
    ): PromiseInterface
    {
        return $this->submitVrboCredentialsAsyncWithHttpInfo($submit_vrbo_credentials_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation submitVrboCredentialsAsyncWithHttpInfo
     *
     * Submit Vrbo credentials for a Connect session
     *
     * @param  \Repull\Model\SubmitVrboCredentialsRequest $submit_vrbo_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitVrboCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function submitVrboCredentialsAsyncWithHttpInfo(
        \Repull\Model\SubmitVrboCredentialsRequest $submit_vrbo_credentials_request,
        string $contentType = self::contentTypes['submitVrboCredentials'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\SubmitBeds24Credentials200Response';
        $request = $this->submitVrboCredentialsRequest($submit_vrbo_credentials_request, $contentType);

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
     * Create request for operation 'submitVrboCredentials'
     *
     * @param  \Repull\Model\SubmitVrboCredentialsRequest $submit_vrbo_credentials_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['submitVrboCredentials'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function submitVrboCredentialsRequest(
        \Repull\Model\SubmitVrboCredentialsRequest $submit_vrbo_credentials_request,
        string $contentType = self::contentTypes['submitVrboCredentials'][0]
    ): Request
    {

        // verify the required parameter 'submit_vrbo_credentials_request' is set
        if ($submit_vrbo_credentials_request === null || (is_array($submit_vrbo_credentials_request) && count($submit_vrbo_credentials_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $submit_vrbo_credentials_request when calling submitVrboCredentials'
            );
        }


        $resourcePath = '/v1/connect/vrbo/credentials';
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
        if (isset($submit_vrbo_credentials_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($submit_vrbo_credentials_request));
            } else {
                $httpBody = $submit_vrbo_credentials_request;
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
     * Operation tokeetConnectCallback
     *
     * Tokeet OAuth callback
     *
     * @param  string $state The signed Connect state Repull sent to Tokeet. (required)
     * @param  string|null $code Authorization code from Tokeet. (optional)
     * @param  string|null $error Set by Tokeet when the host denied access (&#x60;access_denied&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['tokeetConnectCallback'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return void
     */
    public function tokeetConnectCallback(
        string $state,
        ?string $code = null,
        ?string $error = null,
        string $contentType = self::contentTypes['tokeetConnectCallback'][0]
    ): void
    {
        $this->tokeetConnectCallbackWithHttpInfo($state, $code, $error, $contentType);
    }

    /**
     * Operation tokeetConnectCallbackWithHttpInfo
     *
     * Tokeet OAuth callback
     *
     * @param  string $state The signed Connect state Repull sent to Tokeet. (required)
     * @param  string|null $code Authorization code from Tokeet. (optional)
     * @param  string|null $error Set by Tokeet when the host denied access (&#x60;access_denied&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['tokeetConnectCallback'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of null, HTTP status code, HTTP response headers (array of strings)
     */
    public function tokeetConnectCallbackWithHttpInfo(
        string $state,
        ?string $code = null,
        ?string $error = null,
        string $contentType = self::contentTypes['tokeetConnectCallback'][0]
    ): array
    {
        $request = $this->tokeetConnectCallbackRequest($state, $code, $error, $contentType);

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


            return [null, $statusCode, $response->getHeaders()];
        } catch (ApiException $e) {
            switch ($e->getCode()) {
            }
        
            throw $e;
        }
    }

    /**
     * Operation tokeetConnectCallbackAsync
     *
     * Tokeet OAuth callback
     *
     * @param  string $state The signed Connect state Repull sent to Tokeet. (required)
     * @param  string|null $code Authorization code from Tokeet. (optional)
     * @param  string|null $error Set by Tokeet when the host denied access (&#x60;access_denied&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['tokeetConnectCallback'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function tokeetConnectCallbackAsync(
        string $state,
        ?string $code = null,
        ?string $error = null,
        string $contentType = self::contentTypes['tokeetConnectCallback'][0]
    ): PromiseInterface
    {
        return $this->tokeetConnectCallbackAsyncWithHttpInfo($state, $code, $error, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation tokeetConnectCallbackAsyncWithHttpInfo
     *
     * Tokeet OAuth callback
     *
     * @param  string $state The signed Connect state Repull sent to Tokeet. (required)
     * @param  string|null $code Authorization code from Tokeet. (optional)
     * @param  string|null $error Set by Tokeet when the host denied access (&#x60;access_denied&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['tokeetConnectCallback'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function tokeetConnectCallbackAsyncWithHttpInfo(
        string $state,
        ?string $code = null,
        ?string $error = null,
        string $contentType = self::contentTypes['tokeetConnectCallback'][0]
    ): PromiseInterface
    {
        $returnType = '';
        $request = $this->tokeetConnectCallbackRequest($state, $code, $error, $contentType);

        return $this->client
            ->sendAsync($request, $this->createHttpClientOption())
            ->then(
                function ($response) use ($returnType) {
                    return [null, $response->getStatusCode(), $response->getHeaders()];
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
     * Create request for operation 'tokeetConnectCallback'
     *
     * @param  string $state The signed Connect state Repull sent to Tokeet. (required)
     * @param  string|null $code Authorization code from Tokeet. (optional)
     * @param  string|null $error Set by Tokeet when the host denied access (&#x60;access_denied&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['tokeetConnectCallback'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function tokeetConnectCallbackRequest(
        string $state,
        ?string $code = null,
        ?string $error = null,
        string $contentType = self::contentTypes['tokeetConnectCallback'][0]
    ): Request
    {

        // verify the required parameter 'state' is set
        if ($state === null || (is_array($state) && count($state) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $state when calling tokeetConnectCallback'
            );
        }




        $resourcePath = '/v1/connect/tokeet/callback';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $code,
            'code', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $state,
            'state', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            true, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $error,
            'error', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);




        $headers = $this->headerSelector->selectHeaders(
            [],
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
     * Operation updateConnectWritePolicy
     *
     * Change what the app may change in a PMS
     *
     * @param  string $provider PMS provider slug (e.g., hostaway, guesty, ownerrez) (required)
     * @param  \Repull\Model\UpdateConnectWritePolicyRequest $update_connect_write_policy_request update_connect_write_policy_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateConnectWritePolicy'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\GetConnectWritePolicy200Response|\Repull\Model\Error
     */
    public function updateConnectWritePolicy(
        string $provider,
        \Repull\Model\UpdateConnectWritePolicyRequest $update_connect_write_policy_request,
        string $contentType = self::contentTypes['updateConnectWritePolicy'][0]
    ): \Repull\Model\GetConnectWritePolicy200Response|\Repull\Model\Error
    {
        list($response) = $this->updateConnectWritePolicyWithHttpInfo($provider, $update_connect_write_policy_request, $contentType);
        return $response;
    }

    /**
     * Operation updateConnectWritePolicyWithHttpInfo
     *
     * Change what the app may change in a PMS
     *
     * @param  string $provider PMS provider slug (e.g., hostaway, guesty, ownerrez) (required)
     * @param  \Repull\Model\UpdateConnectWritePolicyRequest $update_connect_write_policy_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateConnectWritePolicy'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\GetConnectWritePolicy200Response|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function updateConnectWritePolicyWithHttpInfo(
        string $provider,
        \Repull\Model\UpdateConnectWritePolicyRequest $update_connect_write_policy_request,
        string $contentType = self::contentTypes['updateConnectWritePolicy'][0]
    ): array
    {
        $request = $this->updateConnectWritePolicyRequest($provider, $update_connect_write_policy_request, $contentType);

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
                        '\Repull\Model\GetConnectWritePolicy200Response',
                        $request,
                        $response,
                    );
                case 400:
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
                '\Repull\Model\GetConnectWritePolicy200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\GetConnectWritePolicy200Response',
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
     * Operation updateConnectWritePolicyAsync
     *
     * Change what the app may change in a PMS
     *
     * @param  string $provider PMS provider slug (e.g., hostaway, guesty, ownerrez) (required)
     * @param  \Repull\Model\UpdateConnectWritePolicyRequest $update_connect_write_policy_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateConnectWritePolicy'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function updateConnectWritePolicyAsync(
        string $provider,
        \Repull\Model\UpdateConnectWritePolicyRequest $update_connect_write_policy_request,
        string $contentType = self::contentTypes['updateConnectWritePolicy'][0]
    ): PromiseInterface
    {
        return $this->updateConnectWritePolicyAsyncWithHttpInfo($provider, $update_connect_write_policy_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation updateConnectWritePolicyAsyncWithHttpInfo
     *
     * Change what the app may change in a PMS
     *
     * @param  string $provider PMS provider slug (e.g., hostaway, guesty, ownerrez) (required)
     * @param  \Repull\Model\UpdateConnectWritePolicyRequest $update_connect_write_policy_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateConnectWritePolicy'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function updateConnectWritePolicyAsyncWithHttpInfo(
        string $provider,
        \Repull\Model\UpdateConnectWritePolicyRequest $update_connect_write_policy_request,
        string $contentType = self::contentTypes['updateConnectWritePolicy'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\GetConnectWritePolicy200Response';
        $request = $this->updateConnectWritePolicyRequest($provider, $update_connect_write_policy_request, $contentType);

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
     * Create request for operation 'updateConnectWritePolicy'
     *
     * @param  string $provider PMS provider slug (e.g., hostaway, guesty, ownerrez) (required)
     * @param  \Repull\Model\UpdateConnectWritePolicyRequest $update_connect_write_policy_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateConnectWritePolicy'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function updateConnectWritePolicyRequest(
        string $provider,
        \Repull\Model\UpdateConnectWritePolicyRequest $update_connect_write_policy_request,
        string $contentType = self::contentTypes['updateConnectWritePolicy'][0]
    ): Request
    {

        // verify the required parameter 'provider' is set
        if ($provider === null || (is_array($provider) && count($provider) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $provider when calling updateConnectWritePolicy'
            );
        }

        // verify the required parameter 'update_connect_write_policy_request' is set
        if ($update_connect_write_policy_request === null || (is_array($update_connect_write_policy_request) && count($update_connect_write_policy_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $update_connect_write_policy_request when calling updateConnectWritePolicy'
            );
        }


        $resourcePath = '/v1/connect/{provider}/write-policy';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;



        // path params
        if ($provider !== null) {
            $resourcePath = str_replace(
                '{provider}',
                ObjectSerializer::toPathValue($provider),
                $resourcePath
            );
        }


        $headers = $this->headerSelector->selectHeaders(
            ['application/json', ],
            $contentType,
            $multipart
        );

        // for model (json/xml)
        if (isset($update_connect_write_policy_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($update_connect_write_policy_request));
            } else {
                $httpBody = $update_connect_write_policy_request;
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
     * Operation verifyBookingHotel
     *
     * Verify Booking.com Hotel IDs: one in a Connect session, or many with an API key
     *
     * @param  \Repull\Model\VerifyBookingHotelRequest $verify_booking_hotel_request verify_booking_hotel_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['verifyBookingHotel'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\VerifyBookingHotel200Response|\Repull\Model\Error
     */
    public function verifyBookingHotel(
        \Repull\Model\VerifyBookingHotelRequest $verify_booking_hotel_request,
        string $contentType = self::contentTypes['verifyBookingHotel'][0]
    ): \Repull\Model\VerifyBookingHotel200Response|\Repull\Model\Error
    {
        list($response) = $this->verifyBookingHotelWithHttpInfo($verify_booking_hotel_request, $contentType);
        return $response;
    }

    /**
     * Operation verifyBookingHotelWithHttpInfo
     *
     * Verify Booking.com Hotel IDs: one in a Connect session, or many with an API key
     *
     * @param  \Repull\Model\VerifyBookingHotelRequest $verify_booking_hotel_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['verifyBookingHotel'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\VerifyBookingHotel200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function verifyBookingHotelWithHttpInfo(
        \Repull\Model\VerifyBookingHotelRequest $verify_booking_hotel_request,
        string $contentType = self::contentTypes['verifyBookingHotel'][0]
    ): array
    {
        $request = $this->verifyBookingHotelRequest($verify_booking_hotel_request, $contentType);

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
                        '\Repull\Model\VerifyBookingHotel200Response',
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
                case 410:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 412:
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
                '\Repull\Model\VerifyBookingHotel200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\VerifyBookingHotel200Response',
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
                case 410:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 412:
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
            }
        
            throw $e;
        }
    }

    /**
     * Operation verifyBookingHotelAsync
     *
     * Verify Booking.com Hotel IDs: one in a Connect session, or many with an API key
     *
     * @param  \Repull\Model\VerifyBookingHotelRequest $verify_booking_hotel_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['verifyBookingHotel'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function verifyBookingHotelAsync(
        \Repull\Model\VerifyBookingHotelRequest $verify_booking_hotel_request,
        string $contentType = self::contentTypes['verifyBookingHotel'][0]
    ): PromiseInterface
    {
        return $this->verifyBookingHotelAsyncWithHttpInfo($verify_booking_hotel_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation verifyBookingHotelAsyncWithHttpInfo
     *
     * Verify Booking.com Hotel IDs: one in a Connect session, or many with an API key
     *
     * @param  \Repull\Model\VerifyBookingHotelRequest $verify_booking_hotel_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['verifyBookingHotel'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function verifyBookingHotelAsyncWithHttpInfo(
        \Repull\Model\VerifyBookingHotelRequest $verify_booking_hotel_request,
        string $contentType = self::contentTypes['verifyBookingHotel'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\VerifyBookingHotel200Response';
        $request = $this->verifyBookingHotelRequest($verify_booking_hotel_request, $contentType);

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
     * Create request for operation 'verifyBookingHotel'
     *
     * @param  \Repull\Model\VerifyBookingHotelRequest $verify_booking_hotel_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['verifyBookingHotel'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function verifyBookingHotelRequest(
        \Repull\Model\VerifyBookingHotelRequest $verify_booking_hotel_request,
        string $contentType = self::contentTypes['verifyBookingHotel'][0]
    ): Request
    {

        // verify the required parameter 'verify_booking_hotel_request' is set
        if ($verify_booking_hotel_request === null || (is_array($verify_booking_hotel_request) && count($verify_booking_hotel_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $verify_booking_hotel_request when calling verifyBookingHotel'
            );
        }


        $resourcePath = '/v1/connect/booking/verify';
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
        if (isset($verify_booking_hotel_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($verify_booking_hotel_request));
            } else {
                $httpBody = $verify_booking_hotel_request;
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
     * Operation verifyTiketClaim
     *
     * Claim a tiket.com property in a Connect session
     *
     * @param  \Repull\Model\VerifyTiketClaimRequest $verify_tiket_claim_request verify_tiket_claim_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['verifyTiketClaim'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\TiketConnectClaimResponse|\Repull\Model\Error
     */
    public function verifyTiketClaim(
        \Repull\Model\VerifyTiketClaimRequest $verify_tiket_claim_request,
        string $contentType = self::contentTypes['verifyTiketClaim'][0]
    ): \Repull\Model\TiketConnectClaimResponse|\Repull\Model\Error
    {
        list($response) = $this->verifyTiketClaimWithHttpInfo($verify_tiket_claim_request, $contentType);
        return $response;
    }

    /**
     * Operation verifyTiketClaimWithHttpInfo
     *
     * Claim a tiket.com property in a Connect session
     *
     * @param  \Repull\Model\VerifyTiketClaimRequest $verify_tiket_claim_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['verifyTiketClaim'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\TiketConnectClaimResponse|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function verifyTiketClaimWithHttpInfo(
        \Repull\Model\VerifyTiketClaimRequest $verify_tiket_claim_request,
        string $contentType = self::contentTypes['verifyTiketClaim'][0]
    ): array
    {
        $request = $this->verifyTiketClaimRequest($verify_tiket_claim_request, $contentType);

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
                        '\Repull\Model\TiketConnectClaimResponse',
                        $request,
                        $response,
                    );
                case 400:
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
                case 410:
                    return $this->handleResponseWithDataType(
                        '\Repull\Model\Error',
                        $request,
                        $response,
                    );
                case 412:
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
                '\Repull\Model\TiketConnectClaimResponse',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\TiketConnectClaimResponse',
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
                case 410:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\Error',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
                case 412:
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
            }
        
            throw $e;
        }
    }

    /**
     * Operation verifyTiketClaimAsync
     *
     * Claim a tiket.com property in a Connect session
     *
     * @param  \Repull\Model\VerifyTiketClaimRequest $verify_tiket_claim_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['verifyTiketClaim'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function verifyTiketClaimAsync(
        \Repull\Model\VerifyTiketClaimRequest $verify_tiket_claim_request,
        string $contentType = self::contentTypes['verifyTiketClaim'][0]
    ): PromiseInterface
    {
        return $this->verifyTiketClaimAsyncWithHttpInfo($verify_tiket_claim_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation verifyTiketClaimAsyncWithHttpInfo
     *
     * Claim a tiket.com property in a Connect session
     *
     * @param  \Repull\Model\VerifyTiketClaimRequest $verify_tiket_claim_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['verifyTiketClaim'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function verifyTiketClaimAsyncWithHttpInfo(
        \Repull\Model\VerifyTiketClaimRequest $verify_tiket_claim_request,
        string $contentType = self::contentTypes['verifyTiketClaim'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\TiketConnectClaimResponse';
        $request = $this->verifyTiketClaimRequest($verify_tiket_claim_request, $contentType);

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
     * Create request for operation 'verifyTiketClaim'
     *
     * @param  \Repull\Model\VerifyTiketClaimRequest $verify_tiket_claim_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['verifyTiketClaim'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function verifyTiketClaimRequest(
        \Repull\Model\VerifyTiketClaimRequest $verify_tiket_claim_request,
        string $contentType = self::contentTypes['verifyTiketClaim'][0]
    ): Request
    {

        // verify the required parameter 'verify_tiket_claim_request' is set
        if ($verify_tiket_claim_request === null || (is_array($verify_tiket_claim_request) && count($verify_tiket_claim_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $verify_tiket_claim_request when calling verifyTiketClaim'
            );
        }


        $resourcePath = '/v1/connect/tiket/verify';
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
        if (isset($verify_tiket_claim_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($verify_tiket_claim_request));
            } else {
                $httpBody = $verify_tiket_claim_request;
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
     * Operation vrboLogin
     *
     * Sign in with a Vrbo host account
     *
     * @param  \Repull\Model\VrboLoginRequest $vrbo_login_request vrbo_login_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['vrboLogin'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\VrboLogin200Response
     */
    public function vrboLogin(
        \Repull\Model\VrboLoginRequest $vrbo_login_request,
        string $contentType = self::contentTypes['vrboLogin'][0]
    ): \Repull\Model\VrboLogin200Response
    {
        list($response) = $this->vrboLoginWithHttpInfo($vrbo_login_request, $contentType);
        return $response;
    }

    /**
     * Operation vrboLoginWithHttpInfo
     *
     * Sign in with a Vrbo host account
     *
     * @param  \Repull\Model\VrboLoginRequest $vrbo_login_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['vrboLogin'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\VrboLogin200Response, HTTP status code, HTTP response headers (array of strings)
     */
    public function vrboLoginWithHttpInfo(
        \Repull\Model\VrboLoginRequest $vrbo_login_request,
        string $contentType = self::contentTypes['vrboLogin'][0]
    ): array
    {
        $request = $this->vrboLoginRequest($vrbo_login_request, $contentType);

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
                        '\Repull\Model\VrboLogin200Response',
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
                '\Repull\Model\VrboLogin200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\VrboLogin200Response',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation vrboLoginAsync
     *
     * Sign in with a Vrbo host account
     *
     * @param  \Repull\Model\VrboLoginRequest $vrbo_login_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['vrboLogin'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function vrboLoginAsync(
        \Repull\Model\VrboLoginRequest $vrbo_login_request,
        string $contentType = self::contentTypes['vrboLogin'][0]
    ): PromiseInterface
    {
        return $this->vrboLoginAsyncWithHttpInfo($vrbo_login_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation vrboLoginAsyncWithHttpInfo
     *
     * Sign in with a Vrbo host account
     *
     * @param  \Repull\Model\VrboLoginRequest $vrbo_login_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['vrboLogin'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function vrboLoginAsyncWithHttpInfo(
        \Repull\Model\VrboLoginRequest $vrbo_login_request,
        string $contentType = self::contentTypes['vrboLogin'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\VrboLogin200Response';
        $request = $this->vrboLoginRequest($vrbo_login_request, $contentType);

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
     * Create request for operation 'vrboLogin'
     *
     * @param  \Repull\Model\VrboLoginRequest $vrbo_login_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['vrboLogin'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function vrboLoginRequest(
        \Repull\Model\VrboLoginRequest $vrbo_login_request,
        string $contentType = self::contentTypes['vrboLogin'][0]
    ): Request
    {

        // verify the required parameter 'vrbo_login_request' is set
        if ($vrbo_login_request === null || (is_array($vrbo_login_request) && count($vrbo_login_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $vrbo_login_request when calling vrboLogin'
            );
        }


        $resourcePath = '/v1/connect/vrbo-login/session';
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
        if (isset($vrbo_login_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($vrbo_login_request));
            } else {
                $httpBody = $vrbo_login_request;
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
     * Operation zeevouConnectCallback
     *
     * Zeevou OAuth callback
     *
     * @param  string $state The signed Connect state Repull sent to Zeevou. (required)
     * @param  string|null $code Authorization code from Zeevou. (optional)
     * @param  string|null $error Set by Zeevou when the host denied access (&#x60;access_denied&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['zeevouConnectCallback'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return void
     */
    public function zeevouConnectCallback(
        string $state,
        ?string $code = null,
        ?string $error = null,
        string $contentType = self::contentTypes['zeevouConnectCallback'][0]
    ): void
    {
        $this->zeevouConnectCallbackWithHttpInfo($state, $code, $error, $contentType);
    }

    /**
     * Operation zeevouConnectCallbackWithHttpInfo
     *
     * Zeevou OAuth callback
     *
     * @param  string $state The signed Connect state Repull sent to Zeevou. (required)
     * @param  string|null $code Authorization code from Zeevou. (optional)
     * @param  string|null $error Set by Zeevou when the host denied access (&#x60;access_denied&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['zeevouConnectCallback'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of null, HTTP status code, HTTP response headers (array of strings)
     */
    public function zeevouConnectCallbackWithHttpInfo(
        string $state,
        ?string $code = null,
        ?string $error = null,
        string $contentType = self::contentTypes['zeevouConnectCallback'][0]
    ): array
    {
        $request = $this->zeevouConnectCallbackRequest($state, $code, $error, $contentType);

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


            return [null, $statusCode, $response->getHeaders()];
        } catch (ApiException $e) {
            switch ($e->getCode()) {
            }
        
            throw $e;
        }
    }

    /**
     * Operation zeevouConnectCallbackAsync
     *
     * Zeevou OAuth callback
     *
     * @param  string $state The signed Connect state Repull sent to Zeevou. (required)
     * @param  string|null $code Authorization code from Zeevou. (optional)
     * @param  string|null $error Set by Zeevou when the host denied access (&#x60;access_denied&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['zeevouConnectCallback'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function zeevouConnectCallbackAsync(
        string $state,
        ?string $code = null,
        ?string $error = null,
        string $contentType = self::contentTypes['zeevouConnectCallback'][0]
    ): PromiseInterface
    {
        return $this->zeevouConnectCallbackAsyncWithHttpInfo($state, $code, $error, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation zeevouConnectCallbackAsyncWithHttpInfo
     *
     * Zeevou OAuth callback
     *
     * @param  string $state The signed Connect state Repull sent to Zeevou. (required)
     * @param  string|null $code Authorization code from Zeevou. (optional)
     * @param  string|null $error Set by Zeevou when the host denied access (&#x60;access_denied&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['zeevouConnectCallback'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function zeevouConnectCallbackAsyncWithHttpInfo(
        string $state,
        ?string $code = null,
        ?string $error = null,
        string $contentType = self::contentTypes['zeevouConnectCallback'][0]
    ): PromiseInterface
    {
        $returnType = '';
        $request = $this->zeevouConnectCallbackRequest($state, $code, $error, $contentType);

        return $this->client
            ->sendAsync($request, $this->createHttpClientOption())
            ->then(
                function ($response) use ($returnType) {
                    return [null, $response->getStatusCode(), $response->getHeaders()];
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
     * Create request for operation 'zeevouConnectCallback'
     *
     * @param  string $state The signed Connect state Repull sent to Zeevou. (required)
     * @param  string|null $code Authorization code from Zeevou. (optional)
     * @param  string|null $error Set by Zeevou when the host denied access (&#x60;access_denied&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['zeevouConnectCallback'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function zeevouConnectCallbackRequest(
        string $state,
        ?string $code = null,
        ?string $error = null,
        string $contentType = self::contentTypes['zeevouConnectCallback'][0]
    ): Request
    {

        // verify the required parameter 'state' is set
        if ($state === null || (is_array($state) && count($state) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $state when calling zeevouConnectCallback'
            );
        }




        $resourcePath = '/v1/connect/zeevou/callback';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $code,
            'code', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $state,
            'state', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            true, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $error,
            'error', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);




        $headers = $this->headerSelector->selectHeaders(
            [],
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
