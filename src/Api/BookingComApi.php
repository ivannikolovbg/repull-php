<?php
/**
 * BookingComApi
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
 * BookingComApi Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 */
class BookingComApi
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
        'acknowledgeBookingReservations' => [
            'application/json',
        ],
        'addBookingListingPhotos' => [
            'application/json',
        ],
        'bookingPropertyAction' => [
            'application/json',
        ],
        'bookingSetup' => [
            'application/json',
        ],
        'bulkUpdateBookingHostProfile' => [
            'application/json',
        ],
        'createBookingWebhook' => [
            'application/json',
        ],
        'deleteBookingHostPhoto' => [
            'application/json',
        ],
        'deleteBookingListingPhotos' => [
            'application/json',
        ],
        'deleteBookingWebhook' => [
            'application/json',
        ],
        'getBookingAvailability' => [
            'application/json',
        ],
        'getBookingCharges' => [
            'application/json',
        ],
        'getBookingContent' => [
            'application/json',
        ],
        'getBookingHostProfile' => [
            'application/json',
        ],
        'getBookingListingDetails' => [
            'application/json',
        ],
        'getBookingListingPricing' => [
            'application/json',
        ],
        'getBookingListingQuality' => [
            'application/json',
        ],
        'getBookingListingRooms' => [
            'application/json',
        ],
        'getBookingProperty' => [
            'application/json',
        ],
        'getBookingRoom' => [
            'application/json',
        ],
        'listBookingConversations' => [
            'application/json',
        ],
        'listBookingListingPhotos' => [
            'application/json',
        ],
        'listBookingProperties' => [
            'application/json',
        ],
        'listBookingPropertyRooms' => [
            'application/json',
        ],
        'listBookingReservations' => [
            'application/json',
        ],
        'listBookingReviews' => [
            'application/json',
        ],
        'listBookingRoomNames' => [
            'application/json',
        ],
        'listBookingTransactions' => [
            'application/json',
        ],
        'listBookingWebhooks' => [
            'application/json',
        ],
        'mapBookingRoom' => [
            'application/json',
        ],
        'renameBookingProperty' => [
            'application/json',
        ],
        'renameBookingRoom' => [
            'application/json',
        ],
        'reorderBookingListingPhotos' => [
            'application/json',
        ],
        'replyBookingReview' => [
            'application/json',
        ],
        'sendBookingMessage' => [
            'application/json',
        ],
        'setBookingListingCoverPhoto' => [
            'application/json',
        ],
        'updateBookingAvailability' => [
            'application/json',
        ],
        'updateBookingCharges' => [
            'application/json',
        ],
        'updateBookingContent' => [
            'application/json',
        ],
        'updateBookingHostProfile' => [
            'application/json',
        ],
        'updateBookingListingDetails' => [
            'application/json',
        ],
        'updateBookingListingPhoto' => [
            'application/json',
        ],
        'updateBookingListingPricing' => [
            'application/json',
        ],
        'updateBookingListingRooms' => [
            'application/json',
        ],
        'uploadBookingHostPhoto' => [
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
     * Operation acknowledgeBookingReservations
     *
     * Acknowledge Booking.com reservations
     *
     * @param  \Repull\Model\AcknowledgeBookingReservationsRequest $acknowledge_booking_reservations_request acknowledge_booking_reservations_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['acknowledgeBookingReservations'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\Error|null
     */
    public function acknowledgeBookingReservations(
        \Repull\Model\AcknowledgeBookingReservationsRequest $acknowledge_booking_reservations_request,
        string $contentType = self::contentTypes['acknowledgeBookingReservations'][0]
    ): ?\Repull\Model\Error
    {
        list($response) = $this->acknowledgeBookingReservationsWithHttpInfo($acknowledge_booking_reservations_request, $contentType);
        return $response;
    }

    /**
     * Operation acknowledgeBookingReservationsWithHttpInfo
     *
     * Acknowledge Booking.com reservations
     *
     * @param  \Repull\Model\AcknowledgeBookingReservationsRequest $acknowledge_booking_reservations_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['acknowledgeBookingReservations'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of null, HTTP status code, HTTP response headers (array of strings)
     */
    public function acknowledgeBookingReservationsWithHttpInfo(
        \Repull\Model\AcknowledgeBookingReservationsRequest $acknowledge_booking_reservations_request,
        string $contentType = self::contentTypes['acknowledgeBookingReservations'][0]
    ): array
    {
        $request = $this->acknowledgeBookingReservationsRequest($acknowledge_booking_reservations_request, $contentType);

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
     * Operation acknowledgeBookingReservationsAsync
     *
     * Acknowledge Booking.com reservations
     *
     * @param  \Repull\Model\AcknowledgeBookingReservationsRequest $acknowledge_booking_reservations_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['acknowledgeBookingReservations'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function acknowledgeBookingReservationsAsync(
        \Repull\Model\AcknowledgeBookingReservationsRequest $acknowledge_booking_reservations_request,
        string $contentType = self::contentTypes['acknowledgeBookingReservations'][0]
    ): PromiseInterface
    {
        return $this->acknowledgeBookingReservationsAsyncWithHttpInfo($acknowledge_booking_reservations_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation acknowledgeBookingReservationsAsyncWithHttpInfo
     *
     * Acknowledge Booking.com reservations
     *
     * @param  \Repull\Model\AcknowledgeBookingReservationsRequest $acknowledge_booking_reservations_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['acknowledgeBookingReservations'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function acknowledgeBookingReservationsAsyncWithHttpInfo(
        \Repull\Model\AcknowledgeBookingReservationsRequest $acknowledge_booking_reservations_request,
        string $contentType = self::contentTypes['acknowledgeBookingReservations'][0]
    ): PromiseInterface
    {
        $returnType = '';
        $request = $this->acknowledgeBookingReservationsRequest($acknowledge_booking_reservations_request, $contentType);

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
     * Create request for operation 'acknowledgeBookingReservations'
     *
     * @param  \Repull\Model\AcknowledgeBookingReservationsRequest $acknowledge_booking_reservations_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['acknowledgeBookingReservations'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function acknowledgeBookingReservationsRequest(
        \Repull\Model\AcknowledgeBookingReservationsRequest $acknowledge_booking_reservations_request,
        string $contentType = self::contentTypes['acknowledgeBookingReservations'][0]
    ): Request
    {

        // verify the required parameter 'acknowledge_booking_reservations_request' is set
        if ($acknowledge_booking_reservations_request === null || (is_array($acknowledge_booking_reservations_request) && count($acknowledge_booking_reservations_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $acknowledge_booking_reservations_request when calling acknowledgeBookingReservations'
            );
        }


        $resourcePath = '/v1/channels/booking/reservations';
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
        if (isset($acknowledge_booking_reservations_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($acknowledge_booking_reservations_request));
            } else {
                $httpBody = $acknowledge_booking_reservations_request;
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
     * Operation addBookingListingPhotos
     *
     * Add photos to Booking.com
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  \Repull\Model\AddBookingListingPhotosRequest $add_booking_listing_photos_request add_booking_listing_photos_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['addBookingListingPhotos'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\AddBookingListingPhotos201Response|\Repull\Model\Error
     */
    public function addBookingListingPhotos(
        int $id,
        \Repull\Model\AddBookingListingPhotosRequest $add_booking_listing_photos_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['addBookingListingPhotos'][0]
    ): \Repull\Model\AddBookingListingPhotos201Response|\Repull\Model\Error
    {
        list($response) = $this->addBookingListingPhotosWithHttpInfo($id, $add_booking_listing_photos_request, $hotel_id, $contentType);
        return $response;
    }

    /**
     * Operation addBookingListingPhotosWithHttpInfo
     *
     * Add photos to Booking.com
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  \Repull\Model\AddBookingListingPhotosRequest $add_booking_listing_photos_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['addBookingListingPhotos'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\AddBookingListingPhotos201Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function addBookingListingPhotosWithHttpInfo(
        int $id,
        \Repull\Model\AddBookingListingPhotosRequest $add_booking_listing_photos_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['addBookingListingPhotos'][0]
    ): array
    {
        $request = $this->addBookingListingPhotosRequest($id, $add_booking_listing_photos_request, $hotel_id, $contentType);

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
                        '\Repull\Model\AddBookingListingPhotos201Response',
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
                '\Repull\Model\AddBookingListingPhotos201Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 201:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\AddBookingListingPhotos201Response',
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
     * Operation addBookingListingPhotosAsync
     *
     * Add photos to Booking.com
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  \Repull\Model\AddBookingListingPhotosRequest $add_booking_listing_photos_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['addBookingListingPhotos'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function addBookingListingPhotosAsync(
        int $id,
        \Repull\Model\AddBookingListingPhotosRequest $add_booking_listing_photos_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['addBookingListingPhotos'][0]
    ): PromiseInterface
    {
        return $this->addBookingListingPhotosAsyncWithHttpInfo($id, $add_booking_listing_photos_request, $hotel_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation addBookingListingPhotosAsyncWithHttpInfo
     *
     * Add photos to Booking.com
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  \Repull\Model\AddBookingListingPhotosRequest $add_booking_listing_photos_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['addBookingListingPhotos'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function addBookingListingPhotosAsyncWithHttpInfo(
        int $id,
        \Repull\Model\AddBookingListingPhotosRequest $add_booking_listing_photos_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['addBookingListingPhotos'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\AddBookingListingPhotos201Response';
        $request = $this->addBookingListingPhotosRequest($id, $add_booking_listing_photos_request, $hotel_id, $contentType);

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
     * Create request for operation 'addBookingListingPhotos'
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  \Repull\Model\AddBookingListingPhotosRequest $add_booking_listing_photos_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['addBookingListingPhotos'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function addBookingListingPhotosRequest(
        int $id,
        \Repull\Model\AddBookingListingPhotosRequest $add_booking_listing_photos_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['addBookingListingPhotos'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling addBookingListingPhotos'
            );
        }

        // verify the required parameter 'add_booking_listing_photos_request' is set
        if ($add_booking_listing_photos_request === null || (is_array($add_booking_listing_photos_request) && count($add_booking_listing_photos_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $add_booking_listing_photos_request when calling addBookingListingPhotos'
            );
        }



        $resourcePath = '/v1/channels/booking/listings/{id}/photos';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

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
        if (isset($add_booking_listing_photos_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($add_booking_listing_photos_request));
            } else {
                $httpBody = $add_booking_listing_photos_request;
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
     * Operation bookingPropertyAction
     *
     * Take a property off sale / put it back, or open / close it (unlist/relist/open/close)
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  \Repull\Model\BookingPropertyActionRequest $booking_property_action_request booking_property_action_request (required)
     * @param  string|null $hotel_id Booking.com property to act on, for a listing mapped to more than one. The query-string spelling of the body&#39;s &#x60;hotelId&#x60;; the body wins when both are sent. (optional)
     * @param  string|null $idempotency_key Makes a retry of this request safe. Send a unique string (a UUID generated at the point you build the request) and the response is stored for 24 hours: a repeat with the SAME key replays that stored response — tagged &#x60;Idempotency-Status: cached&#x60; — without running the operation again, so no duplicate reservation, guest or guest message is created.  - Same key while the first request is still in flight → &#x60;409 idempotency_key_in_use&#x60;. - Same key with a DIFFERENT payload → &#x60;422 idempotency_key_reused&#x60;. Generate a new key per distinct request; reuse one only when retrying that exact request. - Retryable outcomes are deliberately not stored, so a retry with the same key runs for real: any status &gt;&#x3D; 500, &#x60;408&#x60;, &#x60;425&#x60; and &#x60;429&#x60;, and the refusals that happen before anything is done and tell you to fix something outside the request first — &#x60;connection_reauth_required&#x60;, &#x60;listing_inactive&#x60;, and the rate/daily limits. Every other answer, including a final refusal such as &#x60;422 airbnb_rejected&#x60;, is stored and replayed. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['bookingPropertyAction'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\BookingPropertyActionResponse|\Repull\Model\Error
     */
    public function bookingPropertyAction(
        int $id,
        \Repull\Model\BookingPropertyActionRequest $booking_property_action_request,
        ?string $hotel_id = null,
        ?string $idempotency_key = null,
        string $contentType = self::contentTypes['bookingPropertyAction'][0]
    ): \Repull\Model\BookingPropertyActionResponse|\Repull\Model\Error
    {
        list($response) = $this->bookingPropertyActionWithHttpInfo($id, $booking_property_action_request, $hotel_id, $idempotency_key, $contentType);
        return $response;
    }

    /**
     * Operation bookingPropertyActionWithHttpInfo
     *
     * Take a property off sale / put it back, or open / close it (unlist/relist/open/close)
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  \Repull\Model\BookingPropertyActionRequest $booking_property_action_request (required)
     * @param  string|null $hotel_id Booking.com property to act on, for a listing mapped to more than one. The query-string spelling of the body&#39;s &#x60;hotelId&#x60;; the body wins when both are sent. (optional)
     * @param  string|null $idempotency_key Makes a retry of this request safe. Send a unique string (a UUID generated at the point you build the request) and the response is stored for 24 hours: a repeat with the SAME key replays that stored response — tagged &#x60;Idempotency-Status: cached&#x60; — without running the operation again, so no duplicate reservation, guest or guest message is created.  - Same key while the first request is still in flight → &#x60;409 idempotency_key_in_use&#x60;. - Same key with a DIFFERENT payload → &#x60;422 idempotency_key_reused&#x60;. Generate a new key per distinct request; reuse one only when retrying that exact request. - Retryable outcomes are deliberately not stored, so a retry with the same key runs for real: any status &gt;&#x3D; 500, &#x60;408&#x60;, &#x60;425&#x60; and &#x60;429&#x60;, and the refusals that happen before anything is done and tell you to fix something outside the request first — &#x60;connection_reauth_required&#x60;, &#x60;listing_inactive&#x60;, and the rate/daily limits. Every other answer, including a final refusal such as &#x60;422 airbnb_rejected&#x60;, is stored and replayed. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['bookingPropertyAction'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\BookingPropertyActionResponse|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function bookingPropertyActionWithHttpInfo(
        int $id,
        \Repull\Model\BookingPropertyActionRequest $booking_property_action_request,
        ?string $hotel_id = null,
        ?string $idempotency_key = null,
        string $contentType = self::contentTypes['bookingPropertyAction'][0]
    ): array
    {
        $request = $this->bookingPropertyActionRequest($id, $booking_property_action_request, $hotel_id, $idempotency_key, $contentType);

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
                        '\Repull\Model\BookingPropertyActionResponse',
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
                case 402:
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
                '\Repull\Model\BookingPropertyActionResponse',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\BookingPropertyActionResponse',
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
                case 402:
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
            }
        
            throw $e;
        }
    }

    /**
     * Operation bookingPropertyActionAsync
     *
     * Take a property off sale / put it back, or open / close it (unlist/relist/open/close)
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  \Repull\Model\BookingPropertyActionRequest $booking_property_action_request (required)
     * @param  string|null $hotel_id Booking.com property to act on, for a listing mapped to more than one. The query-string spelling of the body&#39;s &#x60;hotelId&#x60;; the body wins when both are sent. (optional)
     * @param  string|null $idempotency_key Makes a retry of this request safe. Send a unique string (a UUID generated at the point you build the request) and the response is stored for 24 hours: a repeat with the SAME key replays that stored response — tagged &#x60;Idempotency-Status: cached&#x60; — without running the operation again, so no duplicate reservation, guest or guest message is created.  - Same key while the first request is still in flight → &#x60;409 idempotency_key_in_use&#x60;. - Same key with a DIFFERENT payload → &#x60;422 idempotency_key_reused&#x60;. Generate a new key per distinct request; reuse one only when retrying that exact request. - Retryable outcomes are deliberately not stored, so a retry with the same key runs for real: any status &gt;&#x3D; 500, &#x60;408&#x60;, &#x60;425&#x60; and &#x60;429&#x60;, and the refusals that happen before anything is done and tell you to fix something outside the request first — &#x60;connection_reauth_required&#x60;, &#x60;listing_inactive&#x60;, and the rate/daily limits. Every other answer, including a final refusal such as &#x60;422 airbnb_rejected&#x60;, is stored and replayed. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['bookingPropertyAction'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function bookingPropertyActionAsync(
        int $id,
        \Repull\Model\BookingPropertyActionRequest $booking_property_action_request,
        ?string $hotel_id = null,
        ?string $idempotency_key = null,
        string $contentType = self::contentTypes['bookingPropertyAction'][0]
    ): PromiseInterface
    {
        return $this->bookingPropertyActionAsyncWithHttpInfo($id, $booking_property_action_request, $hotel_id, $idempotency_key, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation bookingPropertyActionAsyncWithHttpInfo
     *
     * Take a property off sale / put it back, or open / close it (unlist/relist/open/close)
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  \Repull\Model\BookingPropertyActionRequest $booking_property_action_request (required)
     * @param  string|null $hotel_id Booking.com property to act on, for a listing mapped to more than one. The query-string spelling of the body&#39;s &#x60;hotelId&#x60;; the body wins when both are sent. (optional)
     * @param  string|null $idempotency_key Makes a retry of this request safe. Send a unique string (a UUID generated at the point you build the request) and the response is stored for 24 hours: a repeat with the SAME key replays that stored response — tagged &#x60;Idempotency-Status: cached&#x60; — without running the operation again, so no duplicate reservation, guest or guest message is created.  - Same key while the first request is still in flight → &#x60;409 idempotency_key_in_use&#x60;. - Same key with a DIFFERENT payload → &#x60;422 idempotency_key_reused&#x60;. Generate a new key per distinct request; reuse one only when retrying that exact request. - Retryable outcomes are deliberately not stored, so a retry with the same key runs for real: any status &gt;&#x3D; 500, &#x60;408&#x60;, &#x60;425&#x60; and &#x60;429&#x60;, and the refusals that happen before anything is done and tell you to fix something outside the request first — &#x60;connection_reauth_required&#x60;, &#x60;listing_inactive&#x60;, and the rate/daily limits. Every other answer, including a final refusal such as &#x60;422 airbnb_rejected&#x60;, is stored and replayed. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['bookingPropertyAction'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function bookingPropertyActionAsyncWithHttpInfo(
        int $id,
        \Repull\Model\BookingPropertyActionRequest $booking_property_action_request,
        ?string $hotel_id = null,
        ?string $idempotency_key = null,
        string $contentType = self::contentTypes['bookingPropertyAction'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\BookingPropertyActionResponse';
        $request = $this->bookingPropertyActionRequest($id, $booking_property_action_request, $hotel_id, $idempotency_key, $contentType);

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
     * Create request for operation 'bookingPropertyAction'
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  \Repull\Model\BookingPropertyActionRequest $booking_property_action_request (required)
     * @param  string|null $hotel_id Booking.com property to act on, for a listing mapped to more than one. The query-string spelling of the body&#39;s &#x60;hotelId&#x60;; the body wins when both are sent. (optional)
     * @param  string|null $idempotency_key Makes a retry of this request safe. Send a unique string (a UUID generated at the point you build the request) and the response is stored for 24 hours: a repeat with the SAME key replays that stored response — tagged &#x60;Idempotency-Status: cached&#x60; — without running the operation again, so no duplicate reservation, guest or guest message is created.  - Same key while the first request is still in flight → &#x60;409 idempotency_key_in_use&#x60;. - Same key with a DIFFERENT payload → &#x60;422 idempotency_key_reused&#x60;. Generate a new key per distinct request; reuse one only when retrying that exact request. - Retryable outcomes are deliberately not stored, so a retry with the same key runs for real: any status &gt;&#x3D; 500, &#x60;408&#x60;, &#x60;425&#x60; and &#x60;429&#x60;, and the refusals that happen before anything is done and tell you to fix something outside the request first — &#x60;connection_reauth_required&#x60;, &#x60;listing_inactive&#x60;, and the rate/daily limits. Every other answer, including a final refusal such as &#x60;422 airbnb_rejected&#x60;, is stored and replayed. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['bookingPropertyAction'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function bookingPropertyActionRequest(
        int $id,
        \Repull\Model\BookingPropertyActionRequest $booking_property_action_request,
        ?string $hotel_id = null,
        ?string $idempotency_key = null,
        string $contentType = self::contentTypes['bookingPropertyAction'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling bookingPropertyAction'
            );
        }

        // verify the required parameter 'booking_property_action_request' is set
        if ($booking_property_action_request === null || (is_array($booking_property_action_request) && count($booking_property_action_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $booking_property_action_request when calling bookingPropertyAction'
            );
        }


        if ($idempotency_key !== null && strlen($idempotency_key) > 255) {
            throw new InvalidArgumentException('invalid length for "$idempotency_key" when calling BookingComApi.bookingPropertyAction, must be smaller than or equal to 255.');
        }
        

        $resourcePath = '/v1/channels/booking/properties/{id}';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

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

        // header params
        if ($idempotency_key !== null) {
            $headerParams['Idempotency-Key'] = ObjectSerializer::toHeaderValue($idempotency_key);
        }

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
        if (isset($booking_property_action_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($booking_property_action_request));
            } else {
                $httpBody = $booking_property_action_request;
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
     * Operation bookingSetup
     *
     * Booking.com property setup actions
     *
     * @param  \Repull\Model\BookingSetupRequest $booking_setup_request booking_setup_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['bookingSetup'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\Error|null
     */
    public function bookingSetup(
        \Repull\Model\BookingSetupRequest $booking_setup_request,
        string $contentType = self::contentTypes['bookingSetup'][0]
    ): ?\Repull\Model\Error
    {
        list($response) = $this->bookingSetupWithHttpInfo($booking_setup_request, $contentType);
        return $response;
    }

    /**
     * Operation bookingSetupWithHttpInfo
     *
     * Booking.com property setup actions
     *
     * @param  \Repull\Model\BookingSetupRequest $booking_setup_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['bookingSetup'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of null, HTTP status code, HTTP response headers (array of strings)
     */
    public function bookingSetupWithHttpInfo(
        \Repull\Model\BookingSetupRequest $booking_setup_request,
        string $contentType = self::contentTypes['bookingSetup'][0]
    ): array
    {
        $request = $this->bookingSetupRequest($booking_setup_request, $contentType);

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
            }
        
            throw $e;
        }
    }

    /**
     * Operation bookingSetupAsync
     *
     * Booking.com property setup actions
     *
     * @param  \Repull\Model\BookingSetupRequest $booking_setup_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['bookingSetup'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function bookingSetupAsync(
        \Repull\Model\BookingSetupRequest $booking_setup_request,
        string $contentType = self::contentTypes['bookingSetup'][0]
    ): PromiseInterface
    {
        return $this->bookingSetupAsyncWithHttpInfo($booking_setup_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation bookingSetupAsyncWithHttpInfo
     *
     * Booking.com property setup actions
     *
     * @param  \Repull\Model\BookingSetupRequest $booking_setup_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['bookingSetup'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function bookingSetupAsyncWithHttpInfo(
        \Repull\Model\BookingSetupRequest $booking_setup_request,
        string $contentType = self::contentTypes['bookingSetup'][0]
    ): PromiseInterface
    {
        $returnType = '';
        $request = $this->bookingSetupRequest($booking_setup_request, $contentType);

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
     * Create request for operation 'bookingSetup'
     *
     * @param  \Repull\Model\BookingSetupRequest $booking_setup_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['bookingSetup'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function bookingSetupRequest(
        \Repull\Model\BookingSetupRequest $booking_setup_request,
        string $contentType = self::contentTypes['bookingSetup'][0]
    ): Request
    {

        // verify the required parameter 'booking_setup_request' is set
        if ($booking_setup_request === null || (is_array($booking_setup_request) && count($booking_setup_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $booking_setup_request when calling bookingSetup'
            );
        }


        $resourcePath = '/v1/channels/booking/setup';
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
        if (isset($booking_setup_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($booking_setup_request));
            } else {
                $httpBody = $booking_setup_request;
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
     * Operation bulkUpdateBookingHostProfile
     *
     * Set the Booking.com host profile on many properties
     *
     * @param  \Repull\Model\BookingHostProfileBulkUpdate $booking_host_profile_bulk_update booking_host_profile_bulk_update (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['bulkUpdateBookingHostProfile'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\BookingHostProfileBulkResponse|\Repull\Model\Error
     */
    public function bulkUpdateBookingHostProfile(
        \Repull\Model\BookingHostProfileBulkUpdate $booking_host_profile_bulk_update,
        string $contentType = self::contentTypes['bulkUpdateBookingHostProfile'][0]
    ): \Repull\Model\BookingHostProfileBulkResponse|\Repull\Model\Error
    {
        list($response) = $this->bulkUpdateBookingHostProfileWithHttpInfo($booking_host_profile_bulk_update, $contentType);
        return $response;
    }

    /**
     * Operation bulkUpdateBookingHostProfileWithHttpInfo
     *
     * Set the Booking.com host profile on many properties
     *
     * @param  \Repull\Model\BookingHostProfileBulkUpdate $booking_host_profile_bulk_update (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['bulkUpdateBookingHostProfile'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\BookingHostProfileBulkResponse|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function bulkUpdateBookingHostProfileWithHttpInfo(
        \Repull\Model\BookingHostProfileBulkUpdate $booking_host_profile_bulk_update,
        string $contentType = self::contentTypes['bulkUpdateBookingHostProfile'][0]
    ): array
    {
        $request = $this->bulkUpdateBookingHostProfileRequest($booking_host_profile_bulk_update, $contentType);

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
                        '\Repull\Model\BookingHostProfileBulkResponse',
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
                '\Repull\Model\BookingHostProfileBulkResponse',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\BookingHostProfileBulkResponse',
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
     * Operation bulkUpdateBookingHostProfileAsync
     *
     * Set the Booking.com host profile on many properties
     *
     * @param  \Repull\Model\BookingHostProfileBulkUpdate $booking_host_profile_bulk_update (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['bulkUpdateBookingHostProfile'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function bulkUpdateBookingHostProfileAsync(
        \Repull\Model\BookingHostProfileBulkUpdate $booking_host_profile_bulk_update,
        string $contentType = self::contentTypes['bulkUpdateBookingHostProfile'][0]
    ): PromiseInterface
    {
        return $this->bulkUpdateBookingHostProfileAsyncWithHttpInfo($booking_host_profile_bulk_update, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation bulkUpdateBookingHostProfileAsyncWithHttpInfo
     *
     * Set the Booking.com host profile on many properties
     *
     * @param  \Repull\Model\BookingHostProfileBulkUpdate $booking_host_profile_bulk_update (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['bulkUpdateBookingHostProfile'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function bulkUpdateBookingHostProfileAsyncWithHttpInfo(
        \Repull\Model\BookingHostProfileBulkUpdate $booking_host_profile_bulk_update,
        string $contentType = self::contentTypes['bulkUpdateBookingHostProfile'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\BookingHostProfileBulkResponse';
        $request = $this->bulkUpdateBookingHostProfileRequest($booking_host_profile_bulk_update, $contentType);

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
     * Create request for operation 'bulkUpdateBookingHostProfile'
     *
     * @param  \Repull\Model\BookingHostProfileBulkUpdate $booking_host_profile_bulk_update (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['bulkUpdateBookingHostProfile'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function bulkUpdateBookingHostProfileRequest(
        \Repull\Model\BookingHostProfileBulkUpdate $booking_host_profile_bulk_update,
        string $contentType = self::contentTypes['bulkUpdateBookingHostProfile'][0]
    ): Request
    {

        // verify the required parameter 'booking_host_profile_bulk_update' is set
        if ($booking_host_profile_bulk_update === null || (is_array($booking_host_profile_bulk_update) && count($booking_host_profile_bulk_update) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $booking_host_profile_bulk_update when calling bulkUpdateBookingHostProfile'
            );
        }


        $resourcePath = '/v1/channels/booking/host-profile';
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
        if (isset($booking_host_profile_bulk_update)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($booking_host_profile_bulk_update));
            } else {
                $httpBody = $booking_host_profile_bulk_update;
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
     * Operation createBookingWebhook
     *
     * Subscribe to a Booking.com notification
     *
     * @param  \Repull\Model\CreateBookingWebhookRequest $create_booking_webhook_request create_booking_webhook_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['createBookingWebhook'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\Error
     * @deprecated
     */
    public function createBookingWebhook(
        \Repull\Model\CreateBookingWebhookRequest $create_booking_webhook_request,
        string $contentType = self::contentTypes['createBookingWebhook'][0]
    ): \Repull\Model\Error
    {
        list($response) = $this->createBookingWebhookWithHttpInfo($create_booking_webhook_request, $contentType);
        return $response;
    }

    /**
     * Operation createBookingWebhookWithHttpInfo
     *
     * Subscribe to a Booking.com notification
     *
     * @param  \Repull\Model\CreateBookingWebhookRequest $create_booking_webhook_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['createBookingWebhook'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of null, HTTP status code, HTTP response headers (array of strings)
     * @deprecated
     */
    public function createBookingWebhookWithHttpInfo(
        \Repull\Model\CreateBookingWebhookRequest $create_booking_webhook_request,
        string $contentType = self::contentTypes['createBookingWebhook'][0]
    ): array
    {
        $request = $this->createBookingWebhookRequest($create_booking_webhook_request, $contentType);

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
     * Operation createBookingWebhookAsync
     *
     * Subscribe to a Booking.com notification
     *
     * @param  \Repull\Model\CreateBookingWebhookRequest $create_booking_webhook_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['createBookingWebhook'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     * @deprecated
     */
    public function createBookingWebhookAsync(
        \Repull\Model\CreateBookingWebhookRequest $create_booking_webhook_request,
        string $contentType = self::contentTypes['createBookingWebhook'][0]
    ): PromiseInterface
    {
        return $this->createBookingWebhookAsyncWithHttpInfo($create_booking_webhook_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation createBookingWebhookAsyncWithHttpInfo
     *
     * Subscribe to a Booking.com notification
     *
     * @param  \Repull\Model\CreateBookingWebhookRequest $create_booking_webhook_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['createBookingWebhook'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     * @deprecated
     */
    public function createBookingWebhookAsyncWithHttpInfo(
        \Repull\Model\CreateBookingWebhookRequest $create_booking_webhook_request,
        string $contentType = self::contentTypes['createBookingWebhook'][0]
    ): PromiseInterface
    {
        $returnType = '';
        $request = $this->createBookingWebhookRequest($create_booking_webhook_request, $contentType);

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
     * Create request for operation 'createBookingWebhook'
     *
     * @param  \Repull\Model\CreateBookingWebhookRequest $create_booking_webhook_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['createBookingWebhook'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     * @deprecated
     */
    public function createBookingWebhookRequest(
        \Repull\Model\CreateBookingWebhookRequest $create_booking_webhook_request,
        string $contentType = self::contentTypes['createBookingWebhook'][0]
    ): Request
    {

        // verify the required parameter 'create_booking_webhook_request' is set
        if ($create_booking_webhook_request === null || (is_array($create_booking_webhook_request) && count($create_booking_webhook_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $create_booking_webhook_request when calling createBookingWebhook'
            );
        }


        $resourcePath = '/v1/channels/booking/webhooks';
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
        if (isset($create_booking_webhook_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($create_booking_webhook_request));
            } else {
                $httpBody = $create_booking_webhook_request;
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
     * Operation deleteBookingHostPhoto
     *
     * Remove a Booking.com host photo or company logo
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['deleteBookingHostPhoto'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\BookingHostPhotoResponse|\Repull\Model\Error|null
     */
    public function deleteBookingHostPhoto(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['deleteBookingHostPhoto'][0]
    ): \Repull\Model\BookingHostPhotoResponse|\Repull\Model\Error|null
    {
        list($response) = $this->deleteBookingHostPhotoWithHttpInfo($id, $hotel_id, $contentType);
        return $response;
    }

    /**
     * Operation deleteBookingHostPhotoWithHttpInfo
     *
     * Remove a Booking.com host photo or company logo
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['deleteBookingHostPhoto'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\BookingHostPhotoResponse|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function deleteBookingHostPhotoWithHttpInfo(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['deleteBookingHostPhoto'][0]
    ): array
    {
        $request = $this->deleteBookingHostPhotoRequest($id, $hotel_id, $contentType);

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
                        '\Repull\Model\BookingHostPhotoResponse',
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
                '\Repull\Model\BookingHostPhotoResponse',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\BookingHostPhotoResponse',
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
     * Operation deleteBookingHostPhotoAsync
     *
     * Remove a Booking.com host photo or company logo
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['deleteBookingHostPhoto'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function deleteBookingHostPhotoAsync(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['deleteBookingHostPhoto'][0]
    ): PromiseInterface
    {
        return $this->deleteBookingHostPhotoAsyncWithHttpInfo($id, $hotel_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation deleteBookingHostPhotoAsyncWithHttpInfo
     *
     * Remove a Booking.com host photo or company logo
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['deleteBookingHostPhoto'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function deleteBookingHostPhotoAsyncWithHttpInfo(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['deleteBookingHostPhoto'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\BookingHostPhotoResponse';
        $request = $this->deleteBookingHostPhotoRequest($id, $hotel_id, $contentType);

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
     * Create request for operation 'deleteBookingHostPhoto'
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['deleteBookingHostPhoto'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function deleteBookingHostPhotoRequest(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['deleteBookingHostPhoto'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling deleteBookingHostPhoto'
            );
        }



        $resourcePath = '/v1/channels/booking/properties/{id}/host-profile/photo';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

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
     * Operation deleteBookingListingPhotos
     *
     * Delete Booking.com photos
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  string $photo_id The &#x60;id&#x60; of the photo to delete (comma-separated for several). (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['deleteBookingListingPhotos'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\DeleteBookingListingPhotos200Response|\Repull\Model\Error
     */
    public function deleteBookingListingPhotos(
        int $id,
        string $photo_id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['deleteBookingListingPhotos'][0]
    ): \Repull\Model\DeleteBookingListingPhotos200Response|\Repull\Model\Error
    {
        list($response) = $this->deleteBookingListingPhotosWithHttpInfo($id, $photo_id, $hotel_id, $contentType);
        return $response;
    }

    /**
     * Operation deleteBookingListingPhotosWithHttpInfo
     *
     * Delete Booking.com photos
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  string $photo_id The &#x60;id&#x60; of the photo to delete (comma-separated for several). (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['deleteBookingListingPhotos'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\DeleteBookingListingPhotos200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function deleteBookingListingPhotosWithHttpInfo(
        int $id,
        string $photo_id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['deleteBookingListingPhotos'][0]
    ): array
    {
        $request = $this->deleteBookingListingPhotosRequest($id, $photo_id, $hotel_id, $contentType);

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
                        '\Repull\Model\DeleteBookingListingPhotos200Response',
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
                '\Repull\Model\DeleteBookingListingPhotos200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\DeleteBookingListingPhotos200Response',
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
     * Operation deleteBookingListingPhotosAsync
     *
     * Delete Booking.com photos
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  string $photo_id The &#x60;id&#x60; of the photo to delete (comma-separated for several). (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['deleteBookingListingPhotos'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function deleteBookingListingPhotosAsync(
        int $id,
        string $photo_id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['deleteBookingListingPhotos'][0]
    ): PromiseInterface
    {
        return $this->deleteBookingListingPhotosAsyncWithHttpInfo($id, $photo_id, $hotel_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation deleteBookingListingPhotosAsyncWithHttpInfo
     *
     * Delete Booking.com photos
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  string $photo_id The &#x60;id&#x60; of the photo to delete (comma-separated for several). (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['deleteBookingListingPhotos'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function deleteBookingListingPhotosAsyncWithHttpInfo(
        int $id,
        string $photo_id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['deleteBookingListingPhotos'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\DeleteBookingListingPhotos200Response';
        $request = $this->deleteBookingListingPhotosRequest($id, $photo_id, $hotel_id, $contentType);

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
     * Create request for operation 'deleteBookingListingPhotos'
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  string $photo_id The &#x60;id&#x60; of the photo to delete (comma-separated for several). (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['deleteBookingListingPhotos'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function deleteBookingListingPhotosRequest(
        int $id,
        string $photo_id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['deleteBookingListingPhotos'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling deleteBookingListingPhotos'
            );
        }

        // verify the required parameter 'photo_id' is set
        if ($photo_id === null || (is_array($photo_id) && count($photo_id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $photo_id when calling deleteBookingListingPhotos'
            );
        }



        $resourcePath = '/v1/channels/booking/listings/{id}/photos';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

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
            $photo_id,
            'photoId', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            true, // required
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
     * Operation deleteBookingWebhook
     *
     * Unsubscribe from a Booking.com notification
     *
     * @param  string $notification_type Booking.com CNS notification type to unsubscribe. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['deleteBookingWebhook'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\Error
     * @deprecated
     */
    public function deleteBookingWebhook(
        string $notification_type,
        string $contentType = self::contentTypes['deleteBookingWebhook'][0]
    ): \Repull\Model\Error
    {
        list($response) = $this->deleteBookingWebhookWithHttpInfo($notification_type, $contentType);
        return $response;
    }

    /**
     * Operation deleteBookingWebhookWithHttpInfo
     *
     * Unsubscribe from a Booking.com notification
     *
     * @param  string $notification_type Booking.com CNS notification type to unsubscribe. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['deleteBookingWebhook'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of null, HTTP status code, HTTP response headers (array of strings)
     * @deprecated
     */
    public function deleteBookingWebhookWithHttpInfo(
        string $notification_type,
        string $contentType = self::contentTypes['deleteBookingWebhook'][0]
    ): array
    {
        $request = $this->deleteBookingWebhookRequest($notification_type, $contentType);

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
     * Operation deleteBookingWebhookAsync
     *
     * Unsubscribe from a Booking.com notification
     *
     * @param  string $notification_type Booking.com CNS notification type to unsubscribe. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['deleteBookingWebhook'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     * @deprecated
     */
    public function deleteBookingWebhookAsync(
        string $notification_type,
        string $contentType = self::contentTypes['deleteBookingWebhook'][0]
    ): PromiseInterface
    {
        return $this->deleteBookingWebhookAsyncWithHttpInfo($notification_type, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation deleteBookingWebhookAsyncWithHttpInfo
     *
     * Unsubscribe from a Booking.com notification
     *
     * @param  string $notification_type Booking.com CNS notification type to unsubscribe. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['deleteBookingWebhook'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     * @deprecated
     */
    public function deleteBookingWebhookAsyncWithHttpInfo(
        string $notification_type,
        string $contentType = self::contentTypes['deleteBookingWebhook'][0]
    ): PromiseInterface
    {
        $returnType = '';
        $request = $this->deleteBookingWebhookRequest($notification_type, $contentType);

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
     * Create request for operation 'deleteBookingWebhook'
     *
     * @param  string $notification_type Booking.com CNS notification type to unsubscribe. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['deleteBookingWebhook'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     * @deprecated
     */
    public function deleteBookingWebhookRequest(
        string $notification_type,
        string $contentType = self::contentTypes['deleteBookingWebhook'][0]
    ): Request
    {

        // verify the required parameter 'notification_type' is set
        if ($notification_type === null || (is_array($notification_type) && count($notification_type) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $notification_type when calling deleteBookingWebhook'
            );
        }


        $resourcePath = '/v1/channels/booking/webhooks';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $notification_type,
            'notification_type', // param base name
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
     * Operation getBookingAvailability
     *
     * Read current Booking.com rates/availability/restrictions
     *
     * @param  string $property_id Booking.com hotel/property id. (required)
     * @param  \DateTime|null $start_date Window start (ISO YYYY-MM-DD). Without it the window starts today. (optional)
     * @param  int|null $number_of_days Window length in days, 1 to 366. Booking.com itself answers at most 31 days per read: a longer window is read in consecutive 31-day Booking.com calls and merged, so &#x60;result&#x60; has every night of it in the same shape as a short read (each room once, its nights in date order). More than 366 returns &#x60;400 invalid_params&#x60;. (optional)
     * @param  string|null $room_id Restrict to a single Booking.com room id. (optional)
     * @param  bool|null $room_level Defaults to &#x60;true&#x60;: availability per room, which is how Booking.com keeps inventory. Send &#x60;false&#x60; for the per-rate read — its &#x60;roomsToSell&#x60; is often 0 for rooms that are on sale. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingAvailability'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\BookingAvailabilityStateResponse|\Repull\Model\Error
     * @deprecated
     */
    public function getBookingAvailability(
        string $property_id,
        ?\DateTime $start_date = null,
        ?int $number_of_days = null,
        ?string $room_id = null,
        ?bool $room_level = null,
        string $contentType = self::contentTypes['getBookingAvailability'][0]
    ): \Repull\Model\BookingAvailabilityStateResponse|\Repull\Model\Error
    {
        list($response) = $this->getBookingAvailabilityWithHttpInfo($property_id, $start_date, $number_of_days, $room_id, $room_level, $contentType);
        return $response;
    }

    /**
     * Operation getBookingAvailabilityWithHttpInfo
     *
     * Read current Booking.com rates/availability/restrictions
     *
     * @param  string $property_id Booking.com hotel/property id. (required)
     * @param  \DateTime|null $start_date Window start (ISO YYYY-MM-DD). Without it the window starts today. (optional)
     * @param  int|null $number_of_days Window length in days, 1 to 366. Booking.com itself answers at most 31 days per read: a longer window is read in consecutive 31-day Booking.com calls and merged, so &#x60;result&#x60; has every night of it in the same shape as a short read (each room once, its nights in date order). More than 366 returns &#x60;400 invalid_params&#x60;. (optional)
     * @param  string|null $room_id Restrict to a single Booking.com room id. (optional)
     * @param  bool|null $room_level Defaults to &#x60;true&#x60;: availability per room, which is how Booking.com keeps inventory. Send &#x60;false&#x60; for the per-rate read — its &#x60;roomsToSell&#x60; is often 0 for rooms that are on sale. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingAvailability'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\BookingAvailabilityStateResponse|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     * @deprecated
     */
    public function getBookingAvailabilityWithHttpInfo(
        string $property_id,
        ?\DateTime $start_date = null,
        ?int $number_of_days = null,
        ?string $room_id = null,
        ?bool $room_level = null,
        string $contentType = self::contentTypes['getBookingAvailability'][0]
    ): array
    {
        $request = $this->getBookingAvailabilityRequest($property_id, $start_date, $number_of_days, $room_id, $room_level, $contentType);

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
                        '\Repull\Model\BookingAvailabilityStateResponse',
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
                '\Repull\Model\BookingAvailabilityStateResponse',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\BookingAvailabilityStateResponse',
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
            }
        
            throw $e;
        }
    }

    /**
     * Operation getBookingAvailabilityAsync
     *
     * Read current Booking.com rates/availability/restrictions
     *
     * @param  string $property_id Booking.com hotel/property id. (required)
     * @param  \DateTime|null $start_date Window start (ISO YYYY-MM-DD). Without it the window starts today. (optional)
     * @param  int|null $number_of_days Window length in days, 1 to 366. Booking.com itself answers at most 31 days per read: a longer window is read in consecutive 31-day Booking.com calls and merged, so &#x60;result&#x60; has every night of it in the same shape as a short read (each room once, its nights in date order). More than 366 returns &#x60;400 invalid_params&#x60;. (optional)
     * @param  string|null $room_id Restrict to a single Booking.com room id. (optional)
     * @param  bool|null $room_level Defaults to &#x60;true&#x60;: availability per room, which is how Booking.com keeps inventory. Send &#x60;false&#x60; for the per-rate read — its &#x60;roomsToSell&#x60; is often 0 for rooms that are on sale. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingAvailability'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     * @deprecated
     */
    public function getBookingAvailabilityAsync(
        string $property_id,
        ?\DateTime $start_date = null,
        ?int $number_of_days = null,
        ?string $room_id = null,
        ?bool $room_level = null,
        string $contentType = self::contentTypes['getBookingAvailability'][0]
    ): PromiseInterface
    {
        return $this->getBookingAvailabilityAsyncWithHttpInfo($property_id, $start_date, $number_of_days, $room_id, $room_level, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation getBookingAvailabilityAsyncWithHttpInfo
     *
     * Read current Booking.com rates/availability/restrictions
     *
     * @param  string $property_id Booking.com hotel/property id. (required)
     * @param  \DateTime|null $start_date Window start (ISO YYYY-MM-DD). Without it the window starts today. (optional)
     * @param  int|null $number_of_days Window length in days, 1 to 366. Booking.com itself answers at most 31 days per read: a longer window is read in consecutive 31-day Booking.com calls and merged, so &#x60;result&#x60; has every night of it in the same shape as a short read (each room once, its nights in date order). More than 366 returns &#x60;400 invalid_params&#x60;. (optional)
     * @param  string|null $room_id Restrict to a single Booking.com room id. (optional)
     * @param  bool|null $room_level Defaults to &#x60;true&#x60;: availability per room, which is how Booking.com keeps inventory. Send &#x60;false&#x60; for the per-rate read — its &#x60;roomsToSell&#x60; is often 0 for rooms that are on sale. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingAvailability'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     * @deprecated
     */
    public function getBookingAvailabilityAsyncWithHttpInfo(
        string $property_id,
        ?\DateTime $start_date = null,
        ?int $number_of_days = null,
        ?string $room_id = null,
        ?bool $room_level = null,
        string $contentType = self::contentTypes['getBookingAvailability'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\BookingAvailabilityStateResponse';
        $request = $this->getBookingAvailabilityRequest($property_id, $start_date, $number_of_days, $room_id, $room_level, $contentType);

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
     * Create request for operation 'getBookingAvailability'
     *
     * @param  string $property_id Booking.com hotel/property id. (required)
     * @param  \DateTime|null $start_date Window start (ISO YYYY-MM-DD). Without it the window starts today. (optional)
     * @param  int|null $number_of_days Window length in days, 1 to 366. Booking.com itself answers at most 31 days per read: a longer window is read in consecutive 31-day Booking.com calls and merged, so &#x60;result&#x60; has every night of it in the same shape as a short read (each room once, its nights in date order). More than 366 returns &#x60;400 invalid_params&#x60;. (optional)
     * @param  string|null $room_id Restrict to a single Booking.com room id. (optional)
     * @param  bool|null $room_level Defaults to &#x60;true&#x60;: availability per room, which is how Booking.com keeps inventory. Send &#x60;false&#x60; for the per-rate read — its &#x60;roomsToSell&#x60; is often 0 for rooms that are on sale. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingAvailability'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     * @deprecated
     */
    public function getBookingAvailabilityRequest(
        string $property_id,
        ?\DateTime $start_date = null,
        ?int $number_of_days = null,
        ?string $room_id = null,
        ?bool $room_level = null,
        string $contentType = self::contentTypes['getBookingAvailability'][0]
    ): Request
    {

        // verify the required parameter 'property_id' is set
        if ($property_id === null || (is_array($property_id) && count($property_id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $property_id when calling getBookingAvailability'
            );
        }


        if ($number_of_days !== null && $number_of_days > 366) {
            throw new InvalidArgumentException('invalid value for "$number_of_days" when calling BookingComApi.getBookingAvailability, must be smaller than or equal to 366.');
        }
        if ($number_of_days !== null && $number_of_days < 1) {
            throw new InvalidArgumentException('invalid value for "$number_of_days" when calling BookingComApi.getBookingAvailability, must be bigger than or equal to 1.');
        }
        



        $resourcePath = '/v1/channels/booking/availability';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $property_id,
            'property_id', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            true, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $start_date,
            'start_date', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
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
            $room_id,
            'room_id', // param base name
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
     * Operation getBookingCharges
     *
     * Get Booking.com charges
     *
     * @param  string $property_id Booking.com hotel/property id. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingCharges'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\GetBookingCharges200Response|\Repull\Model\Error
     */
    public function getBookingCharges(
        string $property_id,
        string $contentType = self::contentTypes['getBookingCharges'][0]
    ): \Repull\Model\GetBookingCharges200Response|\Repull\Model\Error
    {
        list($response) = $this->getBookingChargesWithHttpInfo($property_id, $contentType);
        return $response;
    }

    /**
     * Operation getBookingChargesWithHttpInfo
     *
     * Get Booking.com charges
     *
     * @param  string $property_id Booking.com hotel/property id. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingCharges'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\GetBookingCharges200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function getBookingChargesWithHttpInfo(
        string $property_id,
        string $contentType = self::contentTypes['getBookingCharges'][0]
    ): array
    {
        $request = $this->getBookingChargesRequest($property_id, $contentType);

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
                        '\Repull\Model\GetBookingCharges200Response',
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
                case 429:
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
                '\Repull\Model\GetBookingCharges200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\GetBookingCharges200Response',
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
                case 429:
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
            }
        
            throw $e;
        }
    }

    /**
     * Operation getBookingChargesAsync
     *
     * Get Booking.com charges
     *
     * @param  string $property_id Booking.com hotel/property id. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingCharges'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getBookingChargesAsync(
        string $property_id,
        string $contentType = self::contentTypes['getBookingCharges'][0]
    ): PromiseInterface
    {
        return $this->getBookingChargesAsyncWithHttpInfo($property_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation getBookingChargesAsyncWithHttpInfo
     *
     * Get Booking.com charges
     *
     * @param  string $property_id Booking.com hotel/property id. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingCharges'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getBookingChargesAsyncWithHttpInfo(
        string $property_id,
        string $contentType = self::contentTypes['getBookingCharges'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\GetBookingCharges200Response';
        $request = $this->getBookingChargesRequest($property_id, $contentType);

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
     * Create request for operation 'getBookingCharges'
     *
     * @param  string $property_id Booking.com hotel/property id. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingCharges'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function getBookingChargesRequest(
        string $property_id,
        string $contentType = self::contentTypes['getBookingCharges'][0]
    ): Request
    {

        // verify the required parameter 'property_id' is set
        if ($property_id === null || (is_array($property_id) && count($property_id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $property_id when calling getBookingCharges'
            );
        }


        $resourcePath = '/v1/channels/booking/charges';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $property_id,
            'property_id', // param base name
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
     * Operation getBookingContent
     *
     * Get Booking.com content
     *
     * @param  string $property_id Booking.com property id. (required)
     * @param  string|null $type Which content to read. (optional, default to 'photos')
     * @param  string|null $room_id A Booking.com room id, for &#x60;photos&#x60;, &#x60;facilities&#x60; and &#x60;licences&#x60;. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingContent'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\BookingContentResponse|\Repull\Model\Error
     */
    public function getBookingContent(
        string $property_id,
        ?string $type = 'photos',
        ?string $room_id = null,
        string $contentType = self::contentTypes['getBookingContent'][0]
    ): \Repull\Model\BookingContentResponse|\Repull\Model\Error
    {
        list($response) = $this->getBookingContentWithHttpInfo($property_id, $type, $room_id, $contentType);
        return $response;
    }

    /**
     * Operation getBookingContentWithHttpInfo
     *
     * Get Booking.com content
     *
     * @param  string $property_id Booking.com property id. (required)
     * @param  string|null $type Which content to read. (optional, default to 'photos')
     * @param  string|null $room_id A Booking.com room id, for &#x60;photos&#x60;, &#x60;facilities&#x60; and &#x60;licences&#x60;. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingContent'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\BookingContentResponse|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function getBookingContentWithHttpInfo(
        string $property_id,
        ?string $type = 'photos',
        ?string $room_id = null,
        string $contentType = self::contentTypes['getBookingContent'][0]
    ): array
    {
        $request = $this->getBookingContentRequest($property_id, $type, $room_id, $contentType);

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
                        '\Repull\Model\BookingContentResponse',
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
                '\Repull\Model\BookingContentResponse',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\BookingContentResponse',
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
     * Operation getBookingContentAsync
     *
     * Get Booking.com content
     *
     * @param  string $property_id Booking.com property id. (required)
     * @param  string|null $type Which content to read. (optional, default to 'photos')
     * @param  string|null $room_id A Booking.com room id, for &#x60;photos&#x60;, &#x60;facilities&#x60; and &#x60;licences&#x60;. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingContent'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getBookingContentAsync(
        string $property_id,
        ?string $type = 'photos',
        ?string $room_id = null,
        string $contentType = self::contentTypes['getBookingContent'][0]
    ): PromiseInterface
    {
        return $this->getBookingContentAsyncWithHttpInfo($property_id, $type, $room_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation getBookingContentAsyncWithHttpInfo
     *
     * Get Booking.com content
     *
     * @param  string $property_id Booking.com property id. (required)
     * @param  string|null $type Which content to read. (optional, default to 'photos')
     * @param  string|null $room_id A Booking.com room id, for &#x60;photos&#x60;, &#x60;facilities&#x60; and &#x60;licences&#x60;. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingContent'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getBookingContentAsyncWithHttpInfo(
        string $property_id,
        ?string $type = 'photos',
        ?string $room_id = null,
        string $contentType = self::contentTypes['getBookingContent'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\BookingContentResponse';
        $request = $this->getBookingContentRequest($property_id, $type, $room_id, $contentType);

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
     * Create request for operation 'getBookingContent'
     *
     * @param  string $property_id Booking.com property id. (required)
     * @param  string|null $type Which content to read. (optional, default to 'photos')
     * @param  string|null $room_id A Booking.com room id, for &#x60;photos&#x60;, &#x60;facilities&#x60; and &#x60;licences&#x60;. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingContent'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function getBookingContentRequest(
        string $property_id,
        ?string $type = 'photos',
        ?string $room_id = null,
        string $contentType = self::contentTypes['getBookingContent'][0]
    ): Request
    {

        // verify the required parameter 'property_id' is set
        if ($property_id === null || (is_array($property_id) && count($property_id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $property_id when calling getBookingContent'
            );
        }




        $resourcePath = '/v1/channels/booking/content';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $property_id,
            'property_id', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            true, // required
            null // openApiFormat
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
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $room_id,
            'room_id', // param base name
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
     * Operation getBookingHostProfile
     *
     * Get a Booking.com property&#39;s host profile
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The host profile of the Booking.com property this listing is published under. (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. A read without it uses the oldest mapping (the rest are in &#x60;otherHotelIds&#x60;); a write without it is refused with &#x60;409 ambiguous_booking_mapping&#x60;. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingHostProfile'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\GetBookingHostProfile200Response|\Repull\Model\Error|null
     */
    public function getBookingHostProfile(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getBookingHostProfile'][0]
    ): \Repull\Model\GetBookingHostProfile200Response|\Repull\Model\Error|null
    {
        list($response) = $this->getBookingHostProfileWithHttpInfo($id, $hotel_id, $contentType);
        return $response;
    }

    /**
     * Operation getBookingHostProfileWithHttpInfo
     *
     * Get a Booking.com property&#39;s host profile
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The host profile of the Booking.com property this listing is published under. (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. A read without it uses the oldest mapping (the rest are in &#x60;otherHotelIds&#x60;); a write without it is refused with &#x60;409 ambiguous_booking_mapping&#x60;. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingHostProfile'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\GetBookingHostProfile200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function getBookingHostProfileWithHttpInfo(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getBookingHostProfile'][0]
    ): array
    {
        $request = $this->getBookingHostProfileRequest($id, $hotel_id, $contentType);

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
                        '\Repull\Model\GetBookingHostProfile200Response',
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
                '\Repull\Model\GetBookingHostProfile200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\GetBookingHostProfile200Response',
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
            }
        
            throw $e;
        }
    }

    /**
     * Operation getBookingHostProfileAsync
     *
     * Get a Booking.com property&#39;s host profile
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The host profile of the Booking.com property this listing is published under. (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. A read without it uses the oldest mapping (the rest are in &#x60;otherHotelIds&#x60;); a write without it is refused with &#x60;409 ambiguous_booking_mapping&#x60;. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingHostProfile'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getBookingHostProfileAsync(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getBookingHostProfile'][0]
    ): PromiseInterface
    {
        return $this->getBookingHostProfileAsyncWithHttpInfo($id, $hotel_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation getBookingHostProfileAsyncWithHttpInfo
     *
     * Get a Booking.com property&#39;s host profile
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The host profile of the Booking.com property this listing is published under. (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. A read without it uses the oldest mapping (the rest are in &#x60;otherHotelIds&#x60;); a write without it is refused with &#x60;409 ambiguous_booking_mapping&#x60;. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingHostProfile'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getBookingHostProfileAsyncWithHttpInfo(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getBookingHostProfile'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\GetBookingHostProfile200Response';
        $request = $this->getBookingHostProfileRequest($id, $hotel_id, $contentType);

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
     * Create request for operation 'getBookingHostProfile'
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The host profile of the Booking.com property this listing is published under. (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. A read without it uses the oldest mapping (the rest are in &#x60;otherHotelIds&#x60;); a write without it is refused with &#x60;409 ambiguous_booking_mapping&#x60;. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingHostProfile'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function getBookingHostProfileRequest(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getBookingHostProfile'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling getBookingHostProfile'
            );
        }



        $resourcePath = '/v1/channels/booking/properties/{id}/host-profile';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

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
     * Operation getBookingListingDetails
     *
     * Get the Booking.com room details
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingListingDetails'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\GetBookingListingDetails200Response|\Repull\Model\Error
     */
    public function getBookingListingDetails(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getBookingListingDetails'][0]
    ): \Repull\Model\GetBookingListingDetails200Response|\Repull\Model\Error
    {
        list($response) = $this->getBookingListingDetailsWithHttpInfo($id, $hotel_id, $contentType);
        return $response;
    }

    /**
     * Operation getBookingListingDetailsWithHttpInfo
     *
     * Get the Booking.com room details
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingListingDetails'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\GetBookingListingDetails200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function getBookingListingDetailsWithHttpInfo(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getBookingListingDetails'][0]
    ): array
    {
        $request = $this->getBookingListingDetailsRequest($id, $hotel_id, $contentType);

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
                        '\Repull\Model\GetBookingListingDetails200Response',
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
                '\Repull\Model\GetBookingListingDetails200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\GetBookingListingDetails200Response',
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
     * Operation getBookingListingDetailsAsync
     *
     * Get the Booking.com room details
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingListingDetails'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getBookingListingDetailsAsync(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getBookingListingDetails'][0]
    ): PromiseInterface
    {
        return $this->getBookingListingDetailsAsyncWithHttpInfo($id, $hotel_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation getBookingListingDetailsAsyncWithHttpInfo
     *
     * Get the Booking.com room details
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingListingDetails'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getBookingListingDetailsAsyncWithHttpInfo(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getBookingListingDetails'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\GetBookingListingDetails200Response';
        $request = $this->getBookingListingDetailsRequest($id, $hotel_id, $contentType);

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
     * Create request for operation 'getBookingListingDetails'
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingListingDetails'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function getBookingListingDetailsRequest(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getBookingListingDetails'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling getBookingListingDetails'
            );
        }



        $resourcePath = '/v1/channels/booking/listings/{id}/details';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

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
     * Operation getBookingListingPricing
     *
     * Get Booking.com pricing for a listing
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. Resolved to a Booking.com hotel id via the workspace mapping. (required)
     * @param  \DateTime|null $start_date start_date (optional)
     * @param  int|null $number_of_days Window length in days, 1 to 366. Booking.com answers at most 31 days per read: a longer window is read in consecutive 31-day Booking.com calls and merged into one answer. More than 366 returns &#x60;400 invalid_params&#x60;. (optional)
     * @param  string|null $room_id room_id (optional)
     * @param  bool|null $room_level Defaults to &#x60;true&#x60;: availability per room, which is how Booking.com keeps inventory. Send &#x60;false&#x60; for the per-rate read — its &#x60;roomsToSell&#x60; is often 0 for rooms that are on sale. (optional)
     * @param  string|null $hotel_id Booking.com hotel id, when this listing is published under more than one property. Omit it and a read uses the oldest mapping (reporting the rest in &#x60;otherHotelIds&#x60;), while a write is refused with &#x60;409 ambiguous_booking_mapping&#x60; rather than guess. &#x60;GET /v1/channels/booking/properties&#x60; lists the valid ids. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingListingPricing'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\BookingPricingResponse|\Repull\Model\Error
     */
    public function getBookingListingPricing(
        int $id,
        ?\DateTime $start_date = null,
        ?int $number_of_days = null,
        ?string $room_id = null,
        ?bool $room_level = null,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getBookingListingPricing'][0]
    ): \Repull\Model\BookingPricingResponse|\Repull\Model\Error
    {
        list($response) = $this->getBookingListingPricingWithHttpInfo($id, $start_date, $number_of_days, $room_id, $room_level, $hotel_id, $contentType);
        return $response;
    }

    /**
     * Operation getBookingListingPricingWithHttpInfo
     *
     * Get Booking.com pricing for a listing
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. Resolved to a Booking.com hotel id via the workspace mapping. (required)
     * @param  \DateTime|null $start_date (optional)
     * @param  int|null $number_of_days Window length in days, 1 to 366. Booking.com answers at most 31 days per read: a longer window is read in consecutive 31-day Booking.com calls and merged into one answer. More than 366 returns &#x60;400 invalid_params&#x60;. (optional)
     * @param  string|null $room_id (optional)
     * @param  bool|null $room_level Defaults to &#x60;true&#x60;: availability per room, which is how Booking.com keeps inventory. Send &#x60;false&#x60; for the per-rate read — its &#x60;roomsToSell&#x60; is often 0 for rooms that are on sale. (optional)
     * @param  string|null $hotel_id Booking.com hotel id, when this listing is published under more than one property. Omit it and a read uses the oldest mapping (reporting the rest in &#x60;otherHotelIds&#x60;), while a write is refused with &#x60;409 ambiguous_booking_mapping&#x60; rather than guess. &#x60;GET /v1/channels/booking/properties&#x60; lists the valid ids. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingListingPricing'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\BookingPricingResponse|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function getBookingListingPricingWithHttpInfo(
        int $id,
        ?\DateTime $start_date = null,
        ?int $number_of_days = null,
        ?string $room_id = null,
        ?bool $room_level = null,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getBookingListingPricing'][0]
    ): array
    {
        $request = $this->getBookingListingPricingRequest($id, $start_date, $number_of_days, $room_id, $room_level, $hotel_id, $contentType);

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
                        '\Repull\Model\BookingPricingResponse',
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
                '\Repull\Model\BookingPricingResponse',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\BookingPricingResponse',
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
            }
        
            throw $e;
        }
    }

    /**
     * Operation getBookingListingPricingAsync
     *
     * Get Booking.com pricing for a listing
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. Resolved to a Booking.com hotel id via the workspace mapping. (required)
     * @param  \DateTime|null $start_date (optional)
     * @param  int|null $number_of_days Window length in days, 1 to 366. Booking.com answers at most 31 days per read: a longer window is read in consecutive 31-day Booking.com calls and merged into one answer. More than 366 returns &#x60;400 invalid_params&#x60;. (optional)
     * @param  string|null $room_id (optional)
     * @param  bool|null $room_level Defaults to &#x60;true&#x60;: availability per room, which is how Booking.com keeps inventory. Send &#x60;false&#x60; for the per-rate read — its &#x60;roomsToSell&#x60; is often 0 for rooms that are on sale. (optional)
     * @param  string|null $hotel_id Booking.com hotel id, when this listing is published under more than one property. Omit it and a read uses the oldest mapping (reporting the rest in &#x60;otherHotelIds&#x60;), while a write is refused with &#x60;409 ambiguous_booking_mapping&#x60; rather than guess. &#x60;GET /v1/channels/booking/properties&#x60; lists the valid ids. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingListingPricing'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getBookingListingPricingAsync(
        int $id,
        ?\DateTime $start_date = null,
        ?int $number_of_days = null,
        ?string $room_id = null,
        ?bool $room_level = null,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getBookingListingPricing'][0]
    ): PromiseInterface
    {
        return $this->getBookingListingPricingAsyncWithHttpInfo($id, $start_date, $number_of_days, $room_id, $room_level, $hotel_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation getBookingListingPricingAsyncWithHttpInfo
     *
     * Get Booking.com pricing for a listing
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. Resolved to a Booking.com hotel id via the workspace mapping. (required)
     * @param  \DateTime|null $start_date (optional)
     * @param  int|null $number_of_days Window length in days, 1 to 366. Booking.com answers at most 31 days per read: a longer window is read in consecutive 31-day Booking.com calls and merged into one answer. More than 366 returns &#x60;400 invalid_params&#x60;. (optional)
     * @param  string|null $room_id (optional)
     * @param  bool|null $room_level Defaults to &#x60;true&#x60;: availability per room, which is how Booking.com keeps inventory. Send &#x60;false&#x60; for the per-rate read — its &#x60;roomsToSell&#x60; is often 0 for rooms that are on sale. (optional)
     * @param  string|null $hotel_id Booking.com hotel id, when this listing is published under more than one property. Omit it and a read uses the oldest mapping (reporting the rest in &#x60;otherHotelIds&#x60;), while a write is refused with &#x60;409 ambiguous_booking_mapping&#x60; rather than guess. &#x60;GET /v1/channels/booking/properties&#x60; lists the valid ids. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingListingPricing'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getBookingListingPricingAsyncWithHttpInfo(
        int $id,
        ?\DateTime $start_date = null,
        ?int $number_of_days = null,
        ?string $room_id = null,
        ?bool $room_level = null,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getBookingListingPricing'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\BookingPricingResponse';
        $request = $this->getBookingListingPricingRequest($id, $start_date, $number_of_days, $room_id, $room_level, $hotel_id, $contentType);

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
     * Create request for operation 'getBookingListingPricing'
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. Resolved to a Booking.com hotel id via the workspace mapping. (required)
     * @param  \DateTime|null $start_date (optional)
     * @param  int|null $number_of_days Window length in days, 1 to 366. Booking.com answers at most 31 days per read: a longer window is read in consecutive 31-day Booking.com calls and merged into one answer. More than 366 returns &#x60;400 invalid_params&#x60;. (optional)
     * @param  string|null $room_id (optional)
     * @param  bool|null $room_level Defaults to &#x60;true&#x60;: availability per room, which is how Booking.com keeps inventory. Send &#x60;false&#x60; for the per-rate read — its &#x60;roomsToSell&#x60; is often 0 for rooms that are on sale. (optional)
     * @param  string|null $hotel_id Booking.com hotel id, when this listing is published under more than one property. Omit it and a read uses the oldest mapping (reporting the rest in &#x60;otherHotelIds&#x60;), while a write is refused with &#x60;409 ambiguous_booking_mapping&#x60; rather than guess. &#x60;GET /v1/channels/booking/properties&#x60; lists the valid ids. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingListingPricing'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function getBookingListingPricingRequest(
        int $id,
        ?\DateTime $start_date = null,
        ?int $number_of_days = null,
        ?string $room_id = null,
        ?bool $room_level = null,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getBookingListingPricing'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling getBookingListingPricing'
            );
        }


        if ($number_of_days !== null && $number_of_days > 366) {
            throw new InvalidArgumentException('invalid value for "$number_of_days" when calling BookingComApi.getBookingListingPricing, must be smaller than or equal to 366.');
        }
        if ($number_of_days !== null && $number_of_days < 1) {
            throw new InvalidArgumentException('invalid value for "$number_of_days" when calling BookingComApi.getBookingListingPricing, must be bigger than or equal to 1.');
        }
        




        $resourcePath = '/v1/channels/booking/listings/{id}/pricing';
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
            $room_id,
            'room_id', // param base name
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
            $hotel_id,
            'hotel_id', // param base name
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
     * Operation getBookingListingQuality
     *
     * Get Booking.com listing quality
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingListingQuality'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\GetBookingListingQuality200Response|\Repull\Model\Error
     */
    public function getBookingListingQuality(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getBookingListingQuality'][0]
    ): \Repull\Model\GetBookingListingQuality200Response|\Repull\Model\Error
    {
        list($response) = $this->getBookingListingQualityWithHttpInfo($id, $hotel_id, $contentType);
        return $response;
    }

    /**
     * Operation getBookingListingQualityWithHttpInfo
     *
     * Get Booking.com listing quality
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingListingQuality'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\GetBookingListingQuality200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function getBookingListingQualityWithHttpInfo(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getBookingListingQuality'][0]
    ): array
    {
        $request = $this->getBookingListingQualityRequest($id, $hotel_id, $contentType);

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
                        '\Repull\Model\GetBookingListingQuality200Response',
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
                '\Repull\Model\GetBookingListingQuality200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\GetBookingListingQuality200Response',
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
     * Operation getBookingListingQualityAsync
     *
     * Get Booking.com listing quality
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingListingQuality'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getBookingListingQualityAsync(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getBookingListingQuality'][0]
    ): PromiseInterface
    {
        return $this->getBookingListingQualityAsyncWithHttpInfo($id, $hotel_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation getBookingListingQualityAsyncWithHttpInfo
     *
     * Get Booking.com listing quality
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingListingQuality'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getBookingListingQualityAsyncWithHttpInfo(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getBookingListingQuality'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\GetBookingListingQuality200Response';
        $request = $this->getBookingListingQualityRequest($id, $hotel_id, $contentType);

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
     * Create request for operation 'getBookingListingQuality'
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingListingQuality'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function getBookingListingQualityRequest(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getBookingListingQuality'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling getBookingListingQuality'
            );
        }



        $resourcePath = '/v1/channels/booking/listings/{id}/quality';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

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
     * Operation getBookingListingRooms
     *
     * Get the Booking.com rooms
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingListingRooms'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\GetBookingListingRooms200Response|\Repull\Model\Error
     */
    public function getBookingListingRooms(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getBookingListingRooms'][0]
    ): \Repull\Model\GetBookingListingRooms200Response|\Repull\Model\Error
    {
        list($response) = $this->getBookingListingRoomsWithHttpInfo($id, $hotel_id, $contentType);
        return $response;
    }

    /**
     * Operation getBookingListingRoomsWithHttpInfo
     *
     * Get the Booking.com rooms
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingListingRooms'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\GetBookingListingRooms200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function getBookingListingRoomsWithHttpInfo(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getBookingListingRooms'][0]
    ): array
    {
        $request = $this->getBookingListingRoomsRequest($id, $hotel_id, $contentType);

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
                        '\Repull\Model\GetBookingListingRooms200Response',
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
                '\Repull\Model\GetBookingListingRooms200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\GetBookingListingRooms200Response',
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
     * Operation getBookingListingRoomsAsync
     *
     * Get the Booking.com rooms
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingListingRooms'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getBookingListingRoomsAsync(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getBookingListingRooms'][0]
    ): PromiseInterface
    {
        return $this->getBookingListingRoomsAsyncWithHttpInfo($id, $hotel_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation getBookingListingRoomsAsyncWithHttpInfo
     *
     * Get the Booking.com rooms
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingListingRooms'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getBookingListingRoomsAsyncWithHttpInfo(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getBookingListingRooms'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\GetBookingListingRooms200Response';
        $request = $this->getBookingListingRoomsRequest($id, $hotel_id, $contentType);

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
     * Create request for operation 'getBookingListingRooms'
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingListingRooms'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function getBookingListingRoomsRequest(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getBookingListingRooms'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling getBookingListingRooms'
            );
        }



        $resourcePath = '/v1/channels/booking/listings/{id}/rooms';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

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
     * Operation getBookingProperty
     *
     * Get Booking.com connection for a listing
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingProperty'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\Error|null
     */
    public function getBookingProperty(
        int $id,
        string $contentType = self::contentTypes['getBookingProperty'][0]
    ): ?\Repull\Model\Error
    {
        list($response) = $this->getBookingPropertyWithHttpInfo($id, $contentType);
        return $response;
    }

    /**
     * Operation getBookingPropertyWithHttpInfo
     *
     * Get Booking.com connection for a listing
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingProperty'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of null, HTTP status code, HTTP response headers (array of strings)
     */
    public function getBookingPropertyWithHttpInfo(
        int $id,
        string $contentType = self::contentTypes['getBookingProperty'][0]
    ): array
    {
        $request = $this->getBookingPropertyRequest($id, $contentType);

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
     * Operation getBookingPropertyAsync
     *
     * Get Booking.com connection for a listing
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingProperty'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getBookingPropertyAsync(
        int $id,
        string $contentType = self::contentTypes['getBookingProperty'][0]
    ): PromiseInterface
    {
        return $this->getBookingPropertyAsyncWithHttpInfo($id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation getBookingPropertyAsyncWithHttpInfo
     *
     * Get Booking.com connection for a listing
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingProperty'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getBookingPropertyAsyncWithHttpInfo(
        int $id,
        string $contentType = self::contentTypes['getBookingProperty'][0]
    ): PromiseInterface
    {
        $returnType = '';
        $request = $this->getBookingPropertyRequest($id, $contentType);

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
     * Create request for operation 'getBookingProperty'
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingProperty'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function getBookingPropertyRequest(
        int $id,
        string $contentType = self::contentTypes['getBookingProperty'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling getBookingProperty'
            );
        }


        $resourcePath = '/v1/channels/booking/properties/{id}';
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
     * Operation getBookingRoom
     *
     * Get a Booking.com room&#39;s occupancy and bathrooms
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  string $room_id Booking.com room id. (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is on more than one property. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingRoom'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\BookingRoomSettingsResponse|\Repull\Model\Error
     */
    public function getBookingRoom(
        int $id,
        string $room_id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getBookingRoom'][0]
    ): \Repull\Model\BookingRoomSettingsResponse|\Repull\Model\Error
    {
        list($response) = $this->getBookingRoomWithHttpInfo($id, $room_id, $hotel_id, $contentType);
        return $response;
    }

    /**
     * Operation getBookingRoomWithHttpInfo
     *
     * Get a Booking.com room&#39;s occupancy and bathrooms
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  string $room_id Booking.com room id. (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is on more than one property. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingRoom'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\BookingRoomSettingsResponse|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function getBookingRoomWithHttpInfo(
        int $id,
        string $room_id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getBookingRoom'][0]
    ): array
    {
        $request = $this->getBookingRoomRequest($id, $room_id, $hotel_id, $contentType);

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
                        '\Repull\Model\BookingRoomSettingsResponse',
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
                '\Repull\Model\BookingRoomSettingsResponse',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\BookingRoomSettingsResponse',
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
     * Operation getBookingRoomAsync
     *
     * Get a Booking.com room&#39;s occupancy and bathrooms
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  string $room_id Booking.com room id. (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is on more than one property. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingRoom'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getBookingRoomAsync(
        int $id,
        string $room_id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getBookingRoom'][0]
    ): PromiseInterface
    {
        return $this->getBookingRoomAsyncWithHttpInfo($id, $room_id, $hotel_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation getBookingRoomAsyncWithHttpInfo
     *
     * Get a Booking.com room&#39;s occupancy and bathrooms
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  string $room_id Booking.com room id. (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is on more than one property. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingRoom'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getBookingRoomAsyncWithHttpInfo(
        int $id,
        string $room_id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getBookingRoom'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\BookingRoomSettingsResponse';
        $request = $this->getBookingRoomRequest($id, $room_id, $hotel_id, $contentType);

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
     * Create request for operation 'getBookingRoom'
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  string $room_id Booking.com room id. (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is on more than one property. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getBookingRoom'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function getBookingRoomRequest(
        int $id,
        string $room_id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['getBookingRoom'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling getBookingRoom'
            );
        }

        // verify the required parameter 'room_id' is set
        if ($room_id === null || (is_array($room_id) && count($room_id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $room_id when calling getBookingRoom'
            );
        }



        $resourcePath = '/v1/channels/booking/properties/{id}/rooms/{roomId}';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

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
        if ($id !== null) {
            $resourcePath = str_replace(
                '{id}',
                ObjectSerializer::toPathValue($id),
                $resourcePath
            );
        }
        // path params
        if ($room_id !== null) {
            $resourcePath = str_replace(
                '{roomId}',
                ObjectSerializer::toPathValue($room_id),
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
     * Operation listBookingConversations
     *
     * List Booking.com conversations
     *
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingConversations'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\BookingConversation[]|\Repull\Model\Error
     */
    public function listBookingConversations(
        string $contentType = self::contentTypes['listBookingConversations'][0]
    ): array|\Repull\Model\Error
    {
        list($response) = $this->listBookingConversationsWithHttpInfo($contentType);
        return $response;
    }

    /**
     * Operation listBookingConversationsWithHttpInfo
     *
     * List Booking.com conversations
     *
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingConversations'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\BookingConversation[]|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function listBookingConversationsWithHttpInfo(
        string $contentType = self::contentTypes['listBookingConversations'][0]
    ): array
    {
        $request = $this->listBookingConversationsRequest($contentType);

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
                        '\Repull\Model\BookingConversation[]',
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
                '\Repull\Model\BookingConversation[]',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\BookingConversation[]',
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
     * Operation listBookingConversationsAsync
     *
     * List Booking.com conversations
     *
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingConversations'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function listBookingConversationsAsync(
        string $contentType = self::contentTypes['listBookingConversations'][0]
    ): PromiseInterface
    {
        return $this->listBookingConversationsAsyncWithHttpInfo($contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation listBookingConversationsAsyncWithHttpInfo
     *
     * List Booking.com conversations
     *
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingConversations'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function listBookingConversationsAsyncWithHttpInfo(
        string $contentType = self::contentTypes['listBookingConversations'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\BookingConversation[]';
        $request = $this->listBookingConversationsRequest($contentType);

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
     * Create request for operation 'listBookingConversations'
     *
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingConversations'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function listBookingConversationsRequest(
        string $contentType = self::contentTypes['listBookingConversations'][0]
    ): Request
    {


        $resourcePath = '/v1/channels/booking/messaging';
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
     * Operation listBookingListingPhotos
     *
     * List the Booking.com photos
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingListingPhotos'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\ListBookingListingPhotos200Response|\Repull\Model\Error
     */
    public function listBookingListingPhotos(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['listBookingListingPhotos'][0]
    ): \Repull\Model\ListBookingListingPhotos200Response|\Repull\Model\Error
    {
        list($response) = $this->listBookingListingPhotosWithHttpInfo($id, $hotel_id, $contentType);
        return $response;
    }

    /**
     * Operation listBookingListingPhotosWithHttpInfo
     *
     * List the Booking.com photos
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingListingPhotos'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\ListBookingListingPhotos200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function listBookingListingPhotosWithHttpInfo(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['listBookingListingPhotos'][0]
    ): array
    {
        $request = $this->listBookingListingPhotosRequest($id, $hotel_id, $contentType);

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
                        '\Repull\Model\ListBookingListingPhotos200Response',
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
                '\Repull\Model\ListBookingListingPhotos200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\ListBookingListingPhotos200Response',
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
     * Operation listBookingListingPhotosAsync
     *
     * List the Booking.com photos
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingListingPhotos'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function listBookingListingPhotosAsync(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['listBookingListingPhotos'][0]
    ): PromiseInterface
    {
        return $this->listBookingListingPhotosAsyncWithHttpInfo($id, $hotel_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation listBookingListingPhotosAsyncWithHttpInfo
     *
     * List the Booking.com photos
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingListingPhotos'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function listBookingListingPhotosAsyncWithHttpInfo(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['listBookingListingPhotos'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\ListBookingListingPhotos200Response';
        $request = $this->listBookingListingPhotosRequest($id, $hotel_id, $contentType);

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
     * Create request for operation 'listBookingListingPhotos'
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingListingPhotos'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function listBookingListingPhotosRequest(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['listBookingListingPhotos'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling listBookingListingPhotos'
            );
        }



        $resourcePath = '/v1/channels/booking/listings/{id}/photos';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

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
     * Operation listBookingProperties
     *
     * List Booking.com properties
     *
     * @param  string|null $status &#x60;active&#x60; (default) leaves inactive listings out. &#x60;inactive&#x60; returns only them and &#x60;all&#x60; returns both. An inactive listing comes back with identity fields only (ids, &#x60;name&#x60;, &#x60;city&#x60;, &#x60;status&#x60;, &#x60;inactiveReason&#x60;, its account), which is enough to show what can be activated. Every row carries &#x60;status&#x60;. (optional, default to 'active')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingProperties'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\BookingProperty[]
     */
    public function listBookingProperties(
        ?string $status = 'active',
        string $contentType = self::contentTypes['listBookingProperties'][0]
    ): array
    {
        list($response) = $this->listBookingPropertiesWithHttpInfo($status, $contentType);
        return $response;
    }

    /**
     * Operation listBookingPropertiesWithHttpInfo
     *
     * List Booking.com properties
     *
     * @param  string|null $status &#x60;active&#x60; (default) leaves inactive listings out. &#x60;inactive&#x60; returns only them and &#x60;all&#x60; returns both. An inactive listing comes back with identity fields only (ids, &#x60;name&#x60;, &#x60;city&#x60;, &#x60;status&#x60;, &#x60;inactiveReason&#x60;, its account), which is enough to show what can be activated. Every row carries &#x60;status&#x60;. (optional, default to 'active')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingProperties'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\BookingProperty[], HTTP status code, HTTP response headers (array of strings)
     */
    public function listBookingPropertiesWithHttpInfo(
        ?string $status = 'active',
        string $contentType = self::contentTypes['listBookingProperties'][0]
    ): array
    {
        $request = $this->listBookingPropertiesRequest($status, $contentType);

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
                        '\Repull\Model\BookingProperty[]',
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
                '\Repull\Model\BookingProperty[]',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\BookingProperty[]',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation listBookingPropertiesAsync
     *
     * List Booking.com properties
     *
     * @param  string|null $status &#x60;active&#x60; (default) leaves inactive listings out. &#x60;inactive&#x60; returns only them and &#x60;all&#x60; returns both. An inactive listing comes back with identity fields only (ids, &#x60;name&#x60;, &#x60;city&#x60;, &#x60;status&#x60;, &#x60;inactiveReason&#x60;, its account), which is enough to show what can be activated. Every row carries &#x60;status&#x60;. (optional, default to 'active')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingProperties'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function listBookingPropertiesAsync(
        ?string $status = 'active',
        string $contentType = self::contentTypes['listBookingProperties'][0]
    ): PromiseInterface
    {
        return $this->listBookingPropertiesAsyncWithHttpInfo($status, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation listBookingPropertiesAsyncWithHttpInfo
     *
     * List Booking.com properties
     *
     * @param  string|null $status &#x60;active&#x60; (default) leaves inactive listings out. &#x60;inactive&#x60; returns only them and &#x60;all&#x60; returns both. An inactive listing comes back with identity fields only (ids, &#x60;name&#x60;, &#x60;city&#x60;, &#x60;status&#x60;, &#x60;inactiveReason&#x60;, its account), which is enough to show what can be activated. Every row carries &#x60;status&#x60;. (optional, default to 'active')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingProperties'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function listBookingPropertiesAsyncWithHttpInfo(
        ?string $status = 'active',
        string $contentType = self::contentTypes['listBookingProperties'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\BookingProperty[]';
        $request = $this->listBookingPropertiesRequest($status, $contentType);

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
     * Create request for operation 'listBookingProperties'
     *
     * @param  string|null $status &#x60;active&#x60; (default) leaves inactive listings out. &#x60;inactive&#x60; returns only them and &#x60;all&#x60; returns both. An inactive listing comes back with identity fields only (ids, &#x60;name&#x60;, &#x60;city&#x60;, &#x60;status&#x60;, &#x60;inactiveReason&#x60;, its account), which is enough to show what can be activated. Every row carries &#x60;status&#x60;. (optional, default to 'active')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingProperties'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function listBookingPropertiesRequest(
        ?string $status = 'active',
        string $contentType = self::contentTypes['listBookingProperties'][0]
    ): Request
    {



        $resourcePath = '/v1/channels/booking/properties';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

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
     * Operation listBookingPropertyRooms
     *
     * List Booking.com rooms + rate-plan ids for a listing
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. Resolved to a Booking.com hotel id via the workspace mapping. (required)
     * @param  string|null $hotel_id Booking.com hotel id, when this listing is published under more than one property. Omit it and a read uses the oldest mapping (reporting the rest in &#x60;otherHotelIds&#x60;), while a write is refused with &#x60;409 ambiguous_booking_mapping&#x60; rather than guess. &#x60;GET /v1/channels/booking/properties&#x60; lists the valid ids. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingPropertyRooms'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\BookingRoomsRatesResponse|\Repull\Model\Error
     */
    public function listBookingPropertyRooms(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['listBookingPropertyRooms'][0]
    ): \Repull\Model\BookingRoomsRatesResponse|\Repull\Model\Error
    {
        list($response) = $this->listBookingPropertyRoomsWithHttpInfo($id, $hotel_id, $contentType);
        return $response;
    }

    /**
     * Operation listBookingPropertyRoomsWithHttpInfo
     *
     * List Booking.com rooms + rate-plan ids for a listing
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. Resolved to a Booking.com hotel id via the workspace mapping. (required)
     * @param  string|null $hotel_id Booking.com hotel id, when this listing is published under more than one property. Omit it and a read uses the oldest mapping (reporting the rest in &#x60;otherHotelIds&#x60;), while a write is refused with &#x60;409 ambiguous_booking_mapping&#x60; rather than guess. &#x60;GET /v1/channels/booking/properties&#x60; lists the valid ids. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingPropertyRooms'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\BookingRoomsRatesResponse|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function listBookingPropertyRoomsWithHttpInfo(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['listBookingPropertyRooms'][0]
    ): array
    {
        $request = $this->listBookingPropertyRoomsRequest($id, $hotel_id, $contentType);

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
                        '\Repull\Model\BookingRoomsRatesResponse',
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
                '\Repull\Model\BookingRoomsRatesResponse',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\BookingRoomsRatesResponse',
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
     * Operation listBookingPropertyRoomsAsync
     *
     * List Booking.com rooms + rate-plan ids for a listing
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. Resolved to a Booking.com hotel id via the workspace mapping. (required)
     * @param  string|null $hotel_id Booking.com hotel id, when this listing is published under more than one property. Omit it and a read uses the oldest mapping (reporting the rest in &#x60;otherHotelIds&#x60;), while a write is refused with &#x60;409 ambiguous_booking_mapping&#x60; rather than guess. &#x60;GET /v1/channels/booking/properties&#x60; lists the valid ids. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingPropertyRooms'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function listBookingPropertyRoomsAsync(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['listBookingPropertyRooms'][0]
    ): PromiseInterface
    {
        return $this->listBookingPropertyRoomsAsyncWithHttpInfo($id, $hotel_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation listBookingPropertyRoomsAsyncWithHttpInfo
     *
     * List Booking.com rooms + rate-plan ids for a listing
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. Resolved to a Booking.com hotel id via the workspace mapping. (required)
     * @param  string|null $hotel_id Booking.com hotel id, when this listing is published under more than one property. Omit it and a read uses the oldest mapping (reporting the rest in &#x60;otherHotelIds&#x60;), while a write is refused with &#x60;409 ambiguous_booking_mapping&#x60; rather than guess. &#x60;GET /v1/channels/booking/properties&#x60; lists the valid ids. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingPropertyRooms'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function listBookingPropertyRoomsAsyncWithHttpInfo(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['listBookingPropertyRooms'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\BookingRoomsRatesResponse';
        $request = $this->listBookingPropertyRoomsRequest($id, $hotel_id, $contentType);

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
     * Create request for operation 'listBookingPropertyRooms'
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. Resolved to a Booking.com hotel id via the workspace mapping. (required)
     * @param  string|null $hotel_id Booking.com hotel id, when this listing is published under more than one property. Omit it and a read uses the oldest mapping (reporting the rest in &#x60;otherHotelIds&#x60;), while a write is refused with &#x60;409 ambiguous_booking_mapping&#x60; rather than guess. &#x60;GET /v1/channels/booking/properties&#x60; lists the valid ids. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingPropertyRooms'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function listBookingPropertyRoomsRequest(
        int $id,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['listBookingPropertyRooms'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling listBookingPropertyRooms'
            );
        }



        $resourcePath = '/v1/channels/booking/properties/{id}/rooms';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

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
     * Operation listBookingReservations
     *
     * List Booking.com reservations
     *
     * @param  string|null $type Which set to pull. &#x60;details&#x60; requires &#x60;reservation_id&#x60; + &#x60;hotel_id&#x60;. (optional, default to 'new')
     * @param  string|null $hotel_id Booking.com hotel id — filters &#x60;new&#x60;/&#x60;modified&#x60;, and is required with &#x60;reservation_id&#x60; for details. (optional)
     * @param  string|null $reservation_id Booking.com reservation id — with &#x60;hotel_id&#x60;, returns that reservation&#39;s details. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingReservations'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\ListBookingReservations200Response|\Repull\Model\Error
     */
    public function listBookingReservations(
        ?string $type = 'new',
        ?string $hotel_id = null,
        ?string $reservation_id = null,
        string $contentType = self::contentTypes['listBookingReservations'][0]
    ): \Repull\Model\ListBookingReservations200Response|\Repull\Model\Error
    {
        list($response) = $this->listBookingReservationsWithHttpInfo($type, $hotel_id, $reservation_id, $contentType);
        return $response;
    }

    /**
     * Operation listBookingReservationsWithHttpInfo
     *
     * List Booking.com reservations
     *
     * @param  string|null $type Which set to pull. &#x60;details&#x60; requires &#x60;reservation_id&#x60; + &#x60;hotel_id&#x60;. (optional, default to 'new')
     * @param  string|null $hotel_id Booking.com hotel id — filters &#x60;new&#x60;/&#x60;modified&#x60;, and is required with &#x60;reservation_id&#x60; for details. (optional)
     * @param  string|null $reservation_id Booking.com reservation id — with &#x60;hotel_id&#x60;, returns that reservation&#39;s details. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingReservations'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\ListBookingReservations200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function listBookingReservationsWithHttpInfo(
        ?string $type = 'new',
        ?string $hotel_id = null,
        ?string $reservation_id = null,
        string $contentType = self::contentTypes['listBookingReservations'][0]
    ): array
    {
        $request = $this->listBookingReservationsRequest($type, $hotel_id, $reservation_id, $contentType);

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
                        '\Repull\Model\ListBookingReservations200Response',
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
                case 429:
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
                '\Repull\Model\ListBookingReservations200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\ListBookingReservations200Response',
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
                case 429:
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
     * Operation listBookingReservationsAsync
     *
     * List Booking.com reservations
     *
     * @param  string|null $type Which set to pull. &#x60;details&#x60; requires &#x60;reservation_id&#x60; + &#x60;hotel_id&#x60;. (optional, default to 'new')
     * @param  string|null $hotel_id Booking.com hotel id — filters &#x60;new&#x60;/&#x60;modified&#x60;, and is required with &#x60;reservation_id&#x60; for details. (optional)
     * @param  string|null $reservation_id Booking.com reservation id — with &#x60;hotel_id&#x60;, returns that reservation&#39;s details. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingReservations'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function listBookingReservationsAsync(
        ?string $type = 'new',
        ?string $hotel_id = null,
        ?string $reservation_id = null,
        string $contentType = self::contentTypes['listBookingReservations'][0]
    ): PromiseInterface
    {
        return $this->listBookingReservationsAsyncWithHttpInfo($type, $hotel_id, $reservation_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation listBookingReservationsAsyncWithHttpInfo
     *
     * List Booking.com reservations
     *
     * @param  string|null $type Which set to pull. &#x60;details&#x60; requires &#x60;reservation_id&#x60; + &#x60;hotel_id&#x60;. (optional, default to 'new')
     * @param  string|null $hotel_id Booking.com hotel id — filters &#x60;new&#x60;/&#x60;modified&#x60;, and is required with &#x60;reservation_id&#x60; for details. (optional)
     * @param  string|null $reservation_id Booking.com reservation id — with &#x60;hotel_id&#x60;, returns that reservation&#39;s details. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingReservations'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function listBookingReservationsAsyncWithHttpInfo(
        ?string $type = 'new',
        ?string $hotel_id = null,
        ?string $reservation_id = null,
        string $contentType = self::contentTypes['listBookingReservations'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\ListBookingReservations200Response';
        $request = $this->listBookingReservationsRequest($type, $hotel_id, $reservation_id, $contentType);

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
     * Create request for operation 'listBookingReservations'
     *
     * @param  string|null $type Which set to pull. &#x60;details&#x60; requires &#x60;reservation_id&#x60; + &#x60;hotel_id&#x60;. (optional, default to 'new')
     * @param  string|null $hotel_id Booking.com hotel id — filters &#x60;new&#x60;/&#x60;modified&#x60;, and is required with &#x60;reservation_id&#x60; for details. (optional)
     * @param  string|null $reservation_id Booking.com reservation id — with &#x60;hotel_id&#x60;, returns that reservation&#39;s details. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingReservations'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function listBookingReservationsRequest(
        ?string $type = 'new',
        ?string $hotel_id = null,
        ?string $reservation_id = null,
        string $contentType = self::contentTypes['listBookingReservations'][0]
    ): Request
    {





        $resourcePath = '/v1/channels/booking/reservations';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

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
            $reservation_id,
            'reservation_id', // param base name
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
     * Operation listBookingReviews
     *
     * List Booking.com reviews
     *
     * @param  string $property_id Booking.com hotel/property id. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingReviews'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\Error|null
     */
    public function listBookingReviews(
        string $property_id,
        string $contentType = self::contentTypes['listBookingReviews'][0]
    ): ?\Repull\Model\Error
    {
        list($response) = $this->listBookingReviewsWithHttpInfo($property_id, $contentType);
        return $response;
    }

    /**
     * Operation listBookingReviewsWithHttpInfo
     *
     * List Booking.com reviews
     *
     * @param  string $property_id Booking.com hotel/property id. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingReviews'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of null, HTTP status code, HTTP response headers (array of strings)
     */
    public function listBookingReviewsWithHttpInfo(
        string $property_id,
        string $contentType = self::contentTypes['listBookingReviews'][0]
    ): array
    {
        $request = $this->listBookingReviewsRequest($property_id, $contentType);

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
     * Operation listBookingReviewsAsync
     *
     * List Booking.com reviews
     *
     * @param  string $property_id Booking.com hotel/property id. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingReviews'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function listBookingReviewsAsync(
        string $property_id,
        string $contentType = self::contentTypes['listBookingReviews'][0]
    ): PromiseInterface
    {
        return $this->listBookingReviewsAsyncWithHttpInfo($property_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation listBookingReviewsAsyncWithHttpInfo
     *
     * List Booking.com reviews
     *
     * @param  string $property_id Booking.com hotel/property id. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingReviews'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function listBookingReviewsAsyncWithHttpInfo(
        string $property_id,
        string $contentType = self::contentTypes['listBookingReviews'][0]
    ): PromiseInterface
    {
        $returnType = '';
        $request = $this->listBookingReviewsRequest($property_id, $contentType);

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
     * Create request for operation 'listBookingReviews'
     *
     * @param  string $property_id Booking.com hotel/property id. (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingReviews'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function listBookingReviewsRequest(
        string $property_id,
        string $contentType = self::contentTypes['listBookingReviews'][0]
    ): Request
    {

        // verify the required parameter 'property_id' is set
        if ($property_id === null || (is_array($property_id) && count($property_id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $property_id when calling listBookingReviews'
            );
        }


        $resourcePath = '/v1/channels/booking/reviews';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $property_id,
            'property_id', // param base name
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
     * Operation listBookingRoomNames
     *
     * List the names a Booking.com room can take
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  string $room_id Booking.com room id (&#x60;roomId&#x60; from &#x60;GET /v1/channels/booking/properties/{id}/rooms&#x60;). (required)
     * @param  int|null $unit_type_id List the names of this unit type instead of the room&#39;s own (one of &#x60;unitTypes[].unitTypeId&#x60;). (optional)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Omit it and the oldest mapping is used. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingRoomNames'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\BookingRoomNamesResponse|\Repull\Model\Error
     */
    public function listBookingRoomNames(
        int $id,
        string $room_id,
        ?int $unit_type_id = null,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['listBookingRoomNames'][0]
    ): \Repull\Model\BookingRoomNamesResponse|\Repull\Model\Error
    {
        list($response) = $this->listBookingRoomNamesWithHttpInfo($id, $room_id, $unit_type_id, $hotel_id, $contentType);
        return $response;
    }

    /**
     * Operation listBookingRoomNamesWithHttpInfo
     *
     * List the names a Booking.com room can take
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  string $room_id Booking.com room id (&#x60;roomId&#x60; from &#x60;GET /v1/channels/booking/properties/{id}/rooms&#x60;). (required)
     * @param  int|null $unit_type_id List the names of this unit type instead of the room&#39;s own (one of &#x60;unitTypes[].unitTypeId&#x60;). (optional)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Omit it and the oldest mapping is used. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingRoomNames'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\BookingRoomNamesResponse|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function listBookingRoomNamesWithHttpInfo(
        int $id,
        string $room_id,
        ?int $unit_type_id = null,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['listBookingRoomNames'][0]
    ): array
    {
        $request = $this->listBookingRoomNamesRequest($id, $room_id, $unit_type_id, $hotel_id, $contentType);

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
                        '\Repull\Model\BookingRoomNamesResponse',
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
                '\Repull\Model\BookingRoomNamesResponse',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\BookingRoomNamesResponse',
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
            }
        
            throw $e;
        }
    }

    /**
     * Operation listBookingRoomNamesAsync
     *
     * List the names a Booking.com room can take
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  string $room_id Booking.com room id (&#x60;roomId&#x60; from &#x60;GET /v1/channels/booking/properties/{id}/rooms&#x60;). (required)
     * @param  int|null $unit_type_id List the names of this unit type instead of the room&#39;s own (one of &#x60;unitTypes[].unitTypeId&#x60;). (optional)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Omit it and the oldest mapping is used. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingRoomNames'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function listBookingRoomNamesAsync(
        int $id,
        string $room_id,
        ?int $unit_type_id = null,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['listBookingRoomNames'][0]
    ): PromiseInterface
    {
        return $this->listBookingRoomNamesAsyncWithHttpInfo($id, $room_id, $unit_type_id, $hotel_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation listBookingRoomNamesAsyncWithHttpInfo
     *
     * List the names a Booking.com room can take
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  string $room_id Booking.com room id (&#x60;roomId&#x60; from &#x60;GET /v1/channels/booking/properties/{id}/rooms&#x60;). (required)
     * @param  int|null $unit_type_id List the names of this unit type instead of the room&#39;s own (one of &#x60;unitTypes[].unitTypeId&#x60;). (optional)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Omit it and the oldest mapping is used. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingRoomNames'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function listBookingRoomNamesAsyncWithHttpInfo(
        int $id,
        string $room_id,
        ?int $unit_type_id = null,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['listBookingRoomNames'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\BookingRoomNamesResponse';
        $request = $this->listBookingRoomNamesRequest($id, $room_id, $unit_type_id, $hotel_id, $contentType);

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
     * Create request for operation 'listBookingRoomNames'
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  string $room_id Booking.com room id (&#x60;roomId&#x60; from &#x60;GET /v1/channels/booking/properties/{id}/rooms&#x60;). (required)
     * @param  int|null $unit_type_id List the names of this unit type instead of the room&#39;s own (one of &#x60;unitTypes[].unitTypeId&#x60;). (optional)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Omit it and the oldest mapping is used. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingRoomNames'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function listBookingRoomNamesRequest(
        int $id,
        string $room_id,
        ?int $unit_type_id = null,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['listBookingRoomNames'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling listBookingRoomNames'
            );
        }

        // verify the required parameter 'room_id' is set
        if ($room_id === null || (is_array($room_id) && count($room_id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $room_id when calling listBookingRoomNames'
            );
        }




        $resourcePath = '/v1/channels/booking/properties/{id}/rooms/{roomId}/names';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $unit_type_id,
            'unitTypeId', // param base name
            'integer', // openApiType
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
        if ($id !== null) {
            $resourcePath = str_replace(
                '{id}',
                ObjectSerializer::toPathValue($id),
                $resourcePath
            );
        }
        // path params
        if ($room_id !== null) {
            $resourcePath = str_replace(
                '{roomId}',
                ObjectSerializer::toPathValue($room_id),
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
     * Operation listBookingTransactions
     *
     * List Booking.com transactions (settlement ledger)
     *
     * @param  string|null $type Filter by transaction type, e.g. &#x60;Payout&#x60;, &#x60;Reservation&#x60;, &#x60;Refund&#x60;. (optional)
     * @param  string|null $status Filter by raw status. (optional)
     * @param  bool|null $is_payout When &#x60;true&#x60;, only payout rows (money that reached the host). (optional)
     * @param  int|null $limit Page size (default 100, max 500). (optional)
     * @param  string|null $cursor Opaque pagination cursor from a previous &#x60;pagination.nextCursor&#x60;. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingTransactions'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\ListBookingTransactions200Response
     * @deprecated
     */
    public function listBookingTransactions(
        ?string $type = null,
        ?string $status = null,
        ?bool $is_payout = null,
        ?int $limit = null,
        ?string $cursor = null,
        string $contentType = self::contentTypes['listBookingTransactions'][0]
    ): \Repull\Model\ListBookingTransactions200Response
    {
        list($response) = $this->listBookingTransactionsWithHttpInfo($type, $status, $is_payout, $limit, $cursor, $contentType);
        return $response;
    }

    /**
     * Operation listBookingTransactionsWithHttpInfo
     *
     * List Booking.com transactions (settlement ledger)
     *
     * @param  string|null $type Filter by transaction type, e.g. &#x60;Payout&#x60;, &#x60;Reservation&#x60;, &#x60;Refund&#x60;. (optional)
     * @param  string|null $status Filter by raw status. (optional)
     * @param  bool|null $is_payout When &#x60;true&#x60;, only payout rows (money that reached the host). (optional)
     * @param  int|null $limit Page size (default 100, max 500). (optional)
     * @param  string|null $cursor Opaque pagination cursor from a previous &#x60;pagination.nextCursor&#x60;. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingTransactions'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\ListBookingTransactions200Response, HTTP status code, HTTP response headers (array of strings)
     * @deprecated
     */
    public function listBookingTransactionsWithHttpInfo(
        ?string $type = null,
        ?string $status = null,
        ?bool $is_payout = null,
        ?int $limit = null,
        ?string $cursor = null,
        string $contentType = self::contentTypes['listBookingTransactions'][0]
    ): array
    {
        $request = $this->listBookingTransactionsRequest($type, $status, $is_payout, $limit, $cursor, $contentType);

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
                        '\Repull\Model\ListBookingTransactions200Response',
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
                '\Repull\Model\ListBookingTransactions200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\ListBookingTransactions200Response',
                        $e->getResponseHeaders()
                    );
                    $e->setResponseObject($data);
                    throw $e;
            }
        
            throw $e;
        }
    }

    /**
     * Operation listBookingTransactionsAsync
     *
     * List Booking.com transactions (settlement ledger)
     *
     * @param  string|null $type Filter by transaction type, e.g. &#x60;Payout&#x60;, &#x60;Reservation&#x60;, &#x60;Refund&#x60;. (optional)
     * @param  string|null $status Filter by raw status. (optional)
     * @param  bool|null $is_payout When &#x60;true&#x60;, only payout rows (money that reached the host). (optional)
     * @param  int|null $limit Page size (default 100, max 500). (optional)
     * @param  string|null $cursor Opaque pagination cursor from a previous &#x60;pagination.nextCursor&#x60;. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingTransactions'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     * @deprecated
     */
    public function listBookingTransactionsAsync(
        ?string $type = null,
        ?string $status = null,
        ?bool $is_payout = null,
        ?int $limit = null,
        ?string $cursor = null,
        string $contentType = self::contentTypes['listBookingTransactions'][0]
    ): PromiseInterface
    {
        return $this->listBookingTransactionsAsyncWithHttpInfo($type, $status, $is_payout, $limit, $cursor, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation listBookingTransactionsAsyncWithHttpInfo
     *
     * List Booking.com transactions (settlement ledger)
     *
     * @param  string|null $type Filter by transaction type, e.g. &#x60;Payout&#x60;, &#x60;Reservation&#x60;, &#x60;Refund&#x60;. (optional)
     * @param  string|null $status Filter by raw status. (optional)
     * @param  bool|null $is_payout When &#x60;true&#x60;, only payout rows (money that reached the host). (optional)
     * @param  int|null $limit Page size (default 100, max 500). (optional)
     * @param  string|null $cursor Opaque pagination cursor from a previous &#x60;pagination.nextCursor&#x60;. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingTransactions'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     * @deprecated
     */
    public function listBookingTransactionsAsyncWithHttpInfo(
        ?string $type = null,
        ?string $status = null,
        ?bool $is_payout = null,
        ?int $limit = null,
        ?string $cursor = null,
        string $contentType = self::contentTypes['listBookingTransactions'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\ListBookingTransactions200Response';
        $request = $this->listBookingTransactionsRequest($type, $status, $is_payout, $limit, $cursor, $contentType);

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
     * Create request for operation 'listBookingTransactions'
     *
     * @param  string|null $type Filter by transaction type, e.g. &#x60;Payout&#x60;, &#x60;Reservation&#x60;, &#x60;Refund&#x60;. (optional)
     * @param  string|null $status Filter by raw status. (optional)
     * @param  bool|null $is_payout When &#x60;true&#x60;, only payout rows (money that reached the host). (optional)
     * @param  int|null $limit Page size (default 100, max 500). (optional)
     * @param  string|null $cursor Opaque pagination cursor from a previous &#x60;pagination.nextCursor&#x60;. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingTransactions'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     * @deprecated
     */
    public function listBookingTransactionsRequest(
        ?string $type = null,
        ?string $status = null,
        ?bool $is_payout = null,
        ?int $limit = null,
        ?string $cursor = null,
        string $contentType = self::contentTypes['listBookingTransactions'][0]
    ): Request
    {




        if ($limit !== null && $limit > 500) {
            throw new InvalidArgumentException('invalid value for "$limit" when calling BookingComApi.listBookingTransactions, must be smaller than or equal to 500.');
        }
        if ($limit !== null && $limit < 1) {
            throw new InvalidArgumentException('invalid value for "$limit" when calling BookingComApi.listBookingTransactions, must be bigger than or equal to 1.');
        }
        


        $resourcePath = '/v1/channels/booking/transactions';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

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
            $is_payout,
            'is_payout', // param base name
            'boolean', // openApiType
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
     * Operation listBookingWebhooks
     *
     * List Booking.com webhook subscriptions
     *
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingWebhooks'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\Error
     * @deprecated
     */
    public function listBookingWebhooks(
        string $contentType = self::contentTypes['listBookingWebhooks'][0]
    ): \Repull\Model\Error
    {
        list($response) = $this->listBookingWebhooksWithHttpInfo($contentType);
        return $response;
    }

    /**
     * Operation listBookingWebhooksWithHttpInfo
     *
     * List Booking.com webhook subscriptions
     *
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingWebhooks'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of null, HTTP status code, HTTP response headers (array of strings)
     * @deprecated
     */
    public function listBookingWebhooksWithHttpInfo(
        string $contentType = self::contentTypes['listBookingWebhooks'][0]
    ): array
    {
        $request = $this->listBookingWebhooksRequest($contentType);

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
     * Operation listBookingWebhooksAsync
     *
     * List Booking.com webhook subscriptions
     *
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingWebhooks'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     * @deprecated
     */
    public function listBookingWebhooksAsync(
        string $contentType = self::contentTypes['listBookingWebhooks'][0]
    ): PromiseInterface
    {
        return $this->listBookingWebhooksAsyncWithHttpInfo($contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation listBookingWebhooksAsyncWithHttpInfo
     *
     * List Booking.com webhook subscriptions
     *
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingWebhooks'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     * @deprecated
     */
    public function listBookingWebhooksAsyncWithHttpInfo(
        string $contentType = self::contentTypes['listBookingWebhooks'][0]
    ): PromiseInterface
    {
        $returnType = '';
        $request = $this->listBookingWebhooksRequest($contentType);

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
     * Create request for operation 'listBookingWebhooks'
     *
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listBookingWebhooks'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     * @deprecated
     */
    public function listBookingWebhooksRequest(
        string $contentType = self::contentTypes['listBookingWebhooks'][0]
    ): Request
    {


        $resourcePath = '/v1/channels/booking/webhooks';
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
     * Operation mapBookingRoom
     *
     * Map a Booking.com room to a Repull listing
     *
     * @param  \Repull\Model\MapBookingRoomRequest $map_booking_room_request map_booking_room_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['mapBookingRoom'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\MapBookingRoomResponse|\Repull\Model\Error
     */
    public function mapBookingRoom(
        \Repull\Model\MapBookingRoomRequest $map_booking_room_request,
        string $contentType = self::contentTypes['mapBookingRoom'][0]
    ): \Repull\Model\MapBookingRoomResponse|\Repull\Model\Error
    {
        list($response) = $this->mapBookingRoomWithHttpInfo($map_booking_room_request, $contentType);
        return $response;
    }

    /**
     * Operation mapBookingRoomWithHttpInfo
     *
     * Map a Booking.com room to a Repull listing
     *
     * @param  \Repull\Model\MapBookingRoomRequest $map_booking_room_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['mapBookingRoom'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\MapBookingRoomResponse|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function mapBookingRoomWithHttpInfo(
        \Repull\Model\MapBookingRoomRequest $map_booking_room_request,
        string $contentType = self::contentTypes['mapBookingRoom'][0]
    ): array
    {
        $request = $this->mapBookingRoomRequest($map_booking_room_request, $contentType);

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
                        '\Repull\Model\MapBookingRoomResponse',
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
                '\Repull\Model\MapBookingRoomResponse',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\MapBookingRoomResponse',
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
     * Operation mapBookingRoomAsync
     *
     * Map a Booking.com room to a Repull listing
     *
     * @param  \Repull\Model\MapBookingRoomRequest $map_booking_room_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['mapBookingRoom'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function mapBookingRoomAsync(
        \Repull\Model\MapBookingRoomRequest $map_booking_room_request,
        string $contentType = self::contentTypes['mapBookingRoom'][0]
    ): PromiseInterface
    {
        return $this->mapBookingRoomAsyncWithHttpInfo($map_booking_room_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation mapBookingRoomAsyncWithHttpInfo
     *
     * Map a Booking.com room to a Repull listing
     *
     * @param  \Repull\Model\MapBookingRoomRequest $map_booking_room_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['mapBookingRoom'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function mapBookingRoomAsyncWithHttpInfo(
        \Repull\Model\MapBookingRoomRequest $map_booking_room_request,
        string $contentType = self::contentTypes['mapBookingRoom'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\MapBookingRoomResponse';
        $request = $this->mapBookingRoomRequest($map_booking_room_request, $contentType);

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
     * Create request for operation 'mapBookingRoom'
     *
     * @param  \Repull\Model\MapBookingRoomRequest $map_booking_room_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['mapBookingRoom'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function mapBookingRoomRequest(
        \Repull\Model\MapBookingRoomRequest $map_booking_room_request,
        string $contentType = self::contentTypes['mapBookingRoom'][0]
    ): Request
    {

        // verify the required parameter 'map_booking_room_request' is set
        if ($map_booking_room_request === null || (is_array($map_booking_room_request) && count($map_booking_room_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $map_booking_room_request when calling mapBookingRoom'
            );
        }


        $resourcePath = '/v1/channels/booking/listings/map';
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
        if (isset($map_booking_room_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($map_booking_room_request));
            } else {
                $httpBody = $map_booking_room_request;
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
     * Operation renameBookingProperty
     *
     * Rename a Booking.com property
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  \Repull\Model\BookingPropertyRenameRequest $booking_property_rename_request booking_property_rename_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is on more than one property. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['renameBookingProperty'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\BookingPropertyRenameResponse|\Repull\Model\Error|null
     */
    public function renameBookingProperty(
        int $id,
        \Repull\Model\BookingPropertyRenameRequest $booking_property_rename_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['renameBookingProperty'][0]
    ): \Repull\Model\BookingPropertyRenameResponse|\Repull\Model\Error|null
    {
        list($response) = $this->renameBookingPropertyWithHttpInfo($id, $booking_property_rename_request, $hotel_id, $contentType);
        return $response;
    }

    /**
     * Operation renameBookingPropertyWithHttpInfo
     *
     * Rename a Booking.com property
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  \Repull\Model\BookingPropertyRenameRequest $booking_property_rename_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is on more than one property. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['renameBookingProperty'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\BookingPropertyRenameResponse|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function renameBookingPropertyWithHttpInfo(
        int $id,
        \Repull\Model\BookingPropertyRenameRequest $booking_property_rename_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['renameBookingProperty'][0]
    ): array
    {
        $request = $this->renameBookingPropertyRequest($id, $booking_property_rename_request, $hotel_id, $contentType);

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
                        '\Repull\Model\BookingPropertyRenameResponse',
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
                '\Repull\Model\BookingPropertyRenameResponse',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\BookingPropertyRenameResponse',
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
     * Operation renameBookingPropertyAsync
     *
     * Rename a Booking.com property
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  \Repull\Model\BookingPropertyRenameRequest $booking_property_rename_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is on more than one property. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['renameBookingProperty'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function renameBookingPropertyAsync(
        int $id,
        \Repull\Model\BookingPropertyRenameRequest $booking_property_rename_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['renameBookingProperty'][0]
    ): PromiseInterface
    {
        return $this->renameBookingPropertyAsyncWithHttpInfo($id, $booking_property_rename_request, $hotel_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation renameBookingPropertyAsyncWithHttpInfo
     *
     * Rename a Booking.com property
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  \Repull\Model\BookingPropertyRenameRequest $booking_property_rename_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is on more than one property. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['renameBookingProperty'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function renameBookingPropertyAsyncWithHttpInfo(
        int $id,
        \Repull\Model\BookingPropertyRenameRequest $booking_property_rename_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['renameBookingProperty'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\BookingPropertyRenameResponse';
        $request = $this->renameBookingPropertyRequest($id, $booking_property_rename_request, $hotel_id, $contentType);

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
     * Create request for operation 'renameBookingProperty'
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  \Repull\Model\BookingPropertyRenameRequest $booking_property_rename_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is on more than one property. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['renameBookingProperty'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function renameBookingPropertyRequest(
        int $id,
        \Repull\Model\BookingPropertyRenameRequest $booking_property_rename_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['renameBookingProperty'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling renameBookingProperty'
            );
        }

        // verify the required parameter 'booking_property_rename_request' is set
        if ($booking_property_rename_request === null || (is_array($booking_property_rename_request) && count($booking_property_rename_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $booking_property_rename_request when calling renameBookingProperty'
            );
        }



        $resourcePath = '/v1/channels/booking/properties/{id}';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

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
        if (isset($booking_property_rename_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($booking_property_rename_request));
            } else {
                $httpBody = $booking_property_rename_request;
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
     * Operation renameBookingRoom
     *
     * Change a Booking.com room: name, occupancy, bathrooms
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  string $room_id Booking.com room id (&#x60;roomId&#x60; from &#x60;GET /v1/channels/booking/properties/{id}/rooms&#x60;). (required)
     * @param  \Repull\Model\BookingRoomRenameRequest $booking_room_rename_request booking_room_rename_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Without it such a listing is refused with &#x60;409 ambiguous_booking_mapping&#x60;. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['renameBookingRoom'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\RenameBookingRoom200Response|\Repull\Model\Error|null
     */
    public function renameBookingRoom(
        int $id,
        string $room_id,
        \Repull\Model\BookingRoomRenameRequest $booking_room_rename_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['renameBookingRoom'][0]
    ): \Repull\Model\RenameBookingRoom200Response|\Repull\Model\Error|null
    {
        list($response) = $this->renameBookingRoomWithHttpInfo($id, $room_id, $booking_room_rename_request, $hotel_id, $contentType);
        return $response;
    }

    /**
     * Operation renameBookingRoomWithHttpInfo
     *
     * Change a Booking.com room: name, occupancy, bathrooms
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  string $room_id Booking.com room id (&#x60;roomId&#x60; from &#x60;GET /v1/channels/booking/properties/{id}/rooms&#x60;). (required)
     * @param  \Repull\Model\BookingRoomRenameRequest $booking_room_rename_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Without it such a listing is refused with &#x60;409 ambiguous_booking_mapping&#x60;. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['renameBookingRoom'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\RenameBookingRoom200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function renameBookingRoomWithHttpInfo(
        int $id,
        string $room_id,
        \Repull\Model\BookingRoomRenameRequest $booking_room_rename_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['renameBookingRoom'][0]
    ): array
    {
        $request = $this->renameBookingRoomRequest($id, $room_id, $booking_room_rename_request, $hotel_id, $contentType);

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
                        '\Repull\Model\RenameBookingRoom200Response',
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
                '\Repull\Model\RenameBookingRoom200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\RenameBookingRoom200Response',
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
     * Operation renameBookingRoomAsync
     *
     * Change a Booking.com room: name, occupancy, bathrooms
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  string $room_id Booking.com room id (&#x60;roomId&#x60; from &#x60;GET /v1/channels/booking/properties/{id}/rooms&#x60;). (required)
     * @param  \Repull\Model\BookingRoomRenameRequest $booking_room_rename_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Without it such a listing is refused with &#x60;409 ambiguous_booking_mapping&#x60;. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['renameBookingRoom'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function renameBookingRoomAsync(
        int $id,
        string $room_id,
        \Repull\Model\BookingRoomRenameRequest $booking_room_rename_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['renameBookingRoom'][0]
    ): PromiseInterface
    {
        return $this->renameBookingRoomAsyncWithHttpInfo($id, $room_id, $booking_room_rename_request, $hotel_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation renameBookingRoomAsyncWithHttpInfo
     *
     * Change a Booking.com room: name, occupancy, bathrooms
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  string $room_id Booking.com room id (&#x60;roomId&#x60; from &#x60;GET /v1/channels/booking/properties/{id}/rooms&#x60;). (required)
     * @param  \Repull\Model\BookingRoomRenameRequest $booking_room_rename_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Without it such a listing is refused with &#x60;409 ambiguous_booking_mapping&#x60;. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['renameBookingRoom'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function renameBookingRoomAsyncWithHttpInfo(
        int $id,
        string $room_id,
        \Repull\Model\BookingRoomRenameRequest $booking_room_rename_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['renameBookingRoom'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\RenameBookingRoom200Response';
        $request = $this->renameBookingRoomRequest($id, $room_id, $booking_room_rename_request, $hotel_id, $contentType);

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
     * Create request for operation 'renameBookingRoom'
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  string $room_id Booking.com room id (&#x60;roomId&#x60; from &#x60;GET /v1/channels/booking/properties/{id}/rooms&#x60;). (required)
     * @param  \Repull\Model\BookingRoomRenameRequest $booking_room_rename_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Without it such a listing is refused with &#x60;409 ambiguous_booking_mapping&#x60;. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['renameBookingRoom'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function renameBookingRoomRequest(
        int $id,
        string $room_id,
        \Repull\Model\BookingRoomRenameRequest $booking_room_rename_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['renameBookingRoom'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling renameBookingRoom'
            );
        }

        // verify the required parameter 'room_id' is set
        if ($room_id === null || (is_array($room_id) && count($room_id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $room_id when calling renameBookingRoom'
            );
        }

        // verify the required parameter 'booking_room_rename_request' is set
        if ($booking_room_rename_request === null || (is_array($booking_room_rename_request) && count($booking_room_rename_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $booking_room_rename_request when calling renameBookingRoom'
            );
        }



        $resourcePath = '/v1/channels/booking/properties/{id}/rooms/{roomId}';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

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
        if ($id !== null) {
            $resourcePath = str_replace(
                '{id}',
                ObjectSerializer::toPathValue($id),
                $resourcePath
            );
        }
        // path params
        if ($room_id !== null) {
            $resourcePath = str_replace(
                '{roomId}',
                ObjectSerializer::toPathValue($room_id),
                $resourcePath
            );
        }


        $headers = $this->headerSelector->selectHeaders(
            ['application/json', ],
            $contentType,
            $multipart
        );

        // for model (json/xml)
        if (isset($booking_room_rename_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($booking_room_rename_request));
            } else {
                $httpBody = $booking_room_rename_request;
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
     * Operation reorderBookingListingPhotos
     *
     * Reorder the Booking.com photos
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  \Repull\Model\ReorderBookingListingPhotosRequest $reorder_booking_listing_photos_request reorder_booking_listing_photos_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['reorderBookingListingPhotos'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\ReorderBookingListingPhotos200Response|\Repull\Model\Error
     */
    public function reorderBookingListingPhotos(
        int $id,
        \Repull\Model\ReorderBookingListingPhotosRequest $reorder_booking_listing_photos_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['reorderBookingListingPhotos'][0]
    ): \Repull\Model\ReorderBookingListingPhotos200Response|\Repull\Model\Error
    {
        list($response) = $this->reorderBookingListingPhotosWithHttpInfo($id, $reorder_booking_listing_photos_request, $hotel_id, $contentType);
        return $response;
    }

    /**
     * Operation reorderBookingListingPhotosWithHttpInfo
     *
     * Reorder the Booking.com photos
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  \Repull\Model\ReorderBookingListingPhotosRequest $reorder_booking_listing_photos_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['reorderBookingListingPhotos'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\ReorderBookingListingPhotos200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function reorderBookingListingPhotosWithHttpInfo(
        int $id,
        \Repull\Model\ReorderBookingListingPhotosRequest $reorder_booking_listing_photos_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['reorderBookingListingPhotos'][0]
    ): array
    {
        $request = $this->reorderBookingListingPhotosRequest($id, $reorder_booking_listing_photos_request, $hotel_id, $contentType);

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
                        '\Repull\Model\ReorderBookingListingPhotos200Response',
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
                '\Repull\Model\ReorderBookingListingPhotos200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\ReorderBookingListingPhotos200Response',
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
     * Operation reorderBookingListingPhotosAsync
     *
     * Reorder the Booking.com photos
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  \Repull\Model\ReorderBookingListingPhotosRequest $reorder_booking_listing_photos_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['reorderBookingListingPhotos'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function reorderBookingListingPhotosAsync(
        int $id,
        \Repull\Model\ReorderBookingListingPhotosRequest $reorder_booking_listing_photos_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['reorderBookingListingPhotos'][0]
    ): PromiseInterface
    {
        return $this->reorderBookingListingPhotosAsyncWithHttpInfo($id, $reorder_booking_listing_photos_request, $hotel_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation reorderBookingListingPhotosAsyncWithHttpInfo
     *
     * Reorder the Booking.com photos
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  \Repull\Model\ReorderBookingListingPhotosRequest $reorder_booking_listing_photos_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['reorderBookingListingPhotos'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function reorderBookingListingPhotosAsyncWithHttpInfo(
        int $id,
        \Repull\Model\ReorderBookingListingPhotosRequest $reorder_booking_listing_photos_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['reorderBookingListingPhotos'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\ReorderBookingListingPhotos200Response';
        $request = $this->reorderBookingListingPhotosRequest($id, $reorder_booking_listing_photos_request, $hotel_id, $contentType);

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
     * Create request for operation 'reorderBookingListingPhotos'
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  \Repull\Model\ReorderBookingListingPhotosRequest $reorder_booking_listing_photos_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['reorderBookingListingPhotos'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function reorderBookingListingPhotosRequest(
        int $id,
        \Repull\Model\ReorderBookingListingPhotosRequest $reorder_booking_listing_photos_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['reorderBookingListingPhotos'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling reorderBookingListingPhotos'
            );
        }

        // verify the required parameter 'reorder_booking_listing_photos_request' is set
        if ($reorder_booking_listing_photos_request === null || (is_array($reorder_booking_listing_photos_request) && count($reorder_booking_listing_photos_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $reorder_booking_listing_photos_request when calling reorderBookingListingPhotos'
            );
        }



        $resourcePath = '/v1/channels/booking/listings/{id}/photos/order';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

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
        if (isset($reorder_booking_listing_photos_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($reorder_booking_listing_photos_request));
            } else {
                $httpBody = $reorder_booking_listing_photos_request;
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
     * Operation replyBookingReview
     *
     * Reply to Booking.com review
     *
     * @param  \Repull\Model\ReplyBookingReviewRequest $reply_booking_review_request reply_booking_review_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['replyBookingReview'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\ReplyBookingReview200Response|\Repull\Model\Error
     */
    public function replyBookingReview(
        \Repull\Model\ReplyBookingReviewRequest $reply_booking_review_request,
        string $contentType = self::contentTypes['replyBookingReview'][0]
    ): \Repull\Model\ReplyBookingReview200Response|\Repull\Model\Error
    {
        list($response) = $this->replyBookingReviewWithHttpInfo($reply_booking_review_request, $contentType);
        return $response;
    }

    /**
     * Operation replyBookingReviewWithHttpInfo
     *
     * Reply to Booking.com review
     *
     * @param  \Repull\Model\ReplyBookingReviewRequest $reply_booking_review_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['replyBookingReview'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\ReplyBookingReview200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function replyBookingReviewWithHttpInfo(
        \Repull\Model\ReplyBookingReviewRequest $reply_booking_review_request,
        string $contentType = self::contentTypes['replyBookingReview'][0]
    ): array
    {
        $request = $this->replyBookingReviewRequest($reply_booking_review_request, $contentType);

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
                        '\Repull\Model\ReplyBookingReview200Response',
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
                '\Repull\Model\ReplyBookingReview200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\ReplyBookingReview200Response',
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
     * Operation replyBookingReviewAsync
     *
     * Reply to Booking.com review
     *
     * @param  \Repull\Model\ReplyBookingReviewRequest $reply_booking_review_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['replyBookingReview'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function replyBookingReviewAsync(
        \Repull\Model\ReplyBookingReviewRequest $reply_booking_review_request,
        string $contentType = self::contentTypes['replyBookingReview'][0]
    ): PromiseInterface
    {
        return $this->replyBookingReviewAsyncWithHttpInfo($reply_booking_review_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation replyBookingReviewAsyncWithHttpInfo
     *
     * Reply to Booking.com review
     *
     * @param  \Repull\Model\ReplyBookingReviewRequest $reply_booking_review_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['replyBookingReview'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function replyBookingReviewAsyncWithHttpInfo(
        \Repull\Model\ReplyBookingReviewRequest $reply_booking_review_request,
        string $contentType = self::contentTypes['replyBookingReview'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\ReplyBookingReview200Response';
        $request = $this->replyBookingReviewRequest($reply_booking_review_request, $contentType);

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
     * Create request for operation 'replyBookingReview'
     *
     * @param  \Repull\Model\ReplyBookingReviewRequest $reply_booking_review_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['replyBookingReview'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function replyBookingReviewRequest(
        \Repull\Model\ReplyBookingReviewRequest $reply_booking_review_request,
        string $contentType = self::contentTypes['replyBookingReview'][0]
    ): Request
    {

        // verify the required parameter 'reply_booking_review_request' is set
        if ($reply_booking_review_request === null || (is_array($reply_booking_review_request) && count($reply_booking_review_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $reply_booking_review_request when calling replyBookingReview'
            );
        }


        $resourcePath = '/v1/channels/booking/reviews';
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
        if (isset($reply_booking_review_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($reply_booking_review_request));
            } else {
                $httpBody = $reply_booking_review_request;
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
     * Operation sendBookingMessage
     *
     * Send Booking.com message
     *
     * @param  \Repull\Model\SendBookingMessageRequest $send_booking_message_request send_booking_message_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['sendBookingMessage'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\Error|null
     */
    public function sendBookingMessage(
        \Repull\Model\SendBookingMessageRequest $send_booking_message_request,
        string $contentType = self::contentTypes['sendBookingMessage'][0]
    ): ?\Repull\Model\Error
    {
        list($response) = $this->sendBookingMessageWithHttpInfo($send_booking_message_request, $contentType);
        return $response;
    }

    /**
     * Operation sendBookingMessageWithHttpInfo
     *
     * Send Booking.com message
     *
     * @param  \Repull\Model\SendBookingMessageRequest $send_booking_message_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['sendBookingMessage'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of null, HTTP status code, HTTP response headers (array of strings)
     */
    public function sendBookingMessageWithHttpInfo(
        \Repull\Model\SendBookingMessageRequest $send_booking_message_request,
        string $contentType = self::contentTypes['sendBookingMessage'][0]
    ): array
    {
        $request = $this->sendBookingMessageRequest($send_booking_message_request, $contentType);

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
     * Operation sendBookingMessageAsync
     *
     * Send Booking.com message
     *
     * @param  \Repull\Model\SendBookingMessageRequest $send_booking_message_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['sendBookingMessage'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function sendBookingMessageAsync(
        \Repull\Model\SendBookingMessageRequest $send_booking_message_request,
        string $contentType = self::contentTypes['sendBookingMessage'][0]
    ): PromiseInterface
    {
        return $this->sendBookingMessageAsyncWithHttpInfo($send_booking_message_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation sendBookingMessageAsyncWithHttpInfo
     *
     * Send Booking.com message
     *
     * @param  \Repull\Model\SendBookingMessageRequest $send_booking_message_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['sendBookingMessage'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function sendBookingMessageAsyncWithHttpInfo(
        \Repull\Model\SendBookingMessageRequest $send_booking_message_request,
        string $contentType = self::contentTypes['sendBookingMessage'][0]
    ): PromiseInterface
    {
        $returnType = '';
        $request = $this->sendBookingMessageRequest($send_booking_message_request, $contentType);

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
     * Create request for operation 'sendBookingMessage'
     *
     * @param  \Repull\Model\SendBookingMessageRequest $send_booking_message_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['sendBookingMessage'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function sendBookingMessageRequest(
        \Repull\Model\SendBookingMessageRequest $send_booking_message_request,
        string $contentType = self::contentTypes['sendBookingMessage'][0]
    ): Request
    {

        // verify the required parameter 'send_booking_message_request' is set
        if ($send_booking_message_request === null || (is_array($send_booking_message_request) && count($send_booking_message_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $send_booking_message_request when calling sendBookingMessage'
            );
        }


        $resourcePath = '/v1/channels/booking/messaging';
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
        if (isset($send_booking_message_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($send_booking_message_request));
            } else {
                $httpBody = $send_booking_message_request;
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
     * Operation setBookingListingCoverPhoto
     *
     * Set the Booking.com cover photo
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  \Repull\Model\SetVrboListingCoverPhotoRequest $set_vrbo_listing_cover_photo_request set_vrbo_listing_cover_photo_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['setBookingListingCoverPhoto'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\SetBookingListingCoverPhoto200Response|\Repull\Model\Error
     */
    public function setBookingListingCoverPhoto(
        int $id,
        \Repull\Model\SetVrboListingCoverPhotoRequest $set_vrbo_listing_cover_photo_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['setBookingListingCoverPhoto'][0]
    ): \Repull\Model\SetBookingListingCoverPhoto200Response|\Repull\Model\Error
    {
        list($response) = $this->setBookingListingCoverPhotoWithHttpInfo($id, $set_vrbo_listing_cover_photo_request, $hotel_id, $contentType);
        return $response;
    }

    /**
     * Operation setBookingListingCoverPhotoWithHttpInfo
     *
     * Set the Booking.com cover photo
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  \Repull\Model\SetVrboListingCoverPhotoRequest $set_vrbo_listing_cover_photo_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['setBookingListingCoverPhoto'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\SetBookingListingCoverPhoto200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function setBookingListingCoverPhotoWithHttpInfo(
        int $id,
        \Repull\Model\SetVrboListingCoverPhotoRequest $set_vrbo_listing_cover_photo_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['setBookingListingCoverPhoto'][0]
    ): array
    {
        $request = $this->setBookingListingCoverPhotoRequest($id, $set_vrbo_listing_cover_photo_request, $hotel_id, $contentType);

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
                        '\Repull\Model\SetBookingListingCoverPhoto200Response',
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
                '\Repull\Model\SetBookingListingCoverPhoto200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\SetBookingListingCoverPhoto200Response',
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
     * Operation setBookingListingCoverPhotoAsync
     *
     * Set the Booking.com cover photo
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  \Repull\Model\SetVrboListingCoverPhotoRequest $set_vrbo_listing_cover_photo_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['setBookingListingCoverPhoto'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function setBookingListingCoverPhotoAsync(
        int $id,
        \Repull\Model\SetVrboListingCoverPhotoRequest $set_vrbo_listing_cover_photo_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['setBookingListingCoverPhoto'][0]
    ): PromiseInterface
    {
        return $this->setBookingListingCoverPhotoAsyncWithHttpInfo($id, $set_vrbo_listing_cover_photo_request, $hotel_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation setBookingListingCoverPhotoAsyncWithHttpInfo
     *
     * Set the Booking.com cover photo
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  \Repull\Model\SetVrboListingCoverPhotoRequest $set_vrbo_listing_cover_photo_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['setBookingListingCoverPhoto'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function setBookingListingCoverPhotoAsyncWithHttpInfo(
        int $id,
        \Repull\Model\SetVrboListingCoverPhotoRequest $set_vrbo_listing_cover_photo_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['setBookingListingCoverPhoto'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\SetBookingListingCoverPhoto200Response';
        $request = $this->setBookingListingCoverPhotoRequest($id, $set_vrbo_listing_cover_photo_request, $hotel_id, $contentType);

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
     * Create request for operation 'setBookingListingCoverPhoto'
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  \Repull\Model\SetVrboListingCoverPhotoRequest $set_vrbo_listing_cover_photo_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['setBookingListingCoverPhoto'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function setBookingListingCoverPhotoRequest(
        int $id,
        \Repull\Model\SetVrboListingCoverPhotoRequest $set_vrbo_listing_cover_photo_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['setBookingListingCoverPhoto'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling setBookingListingCoverPhoto'
            );
        }

        // verify the required parameter 'set_vrbo_listing_cover_photo_request' is set
        if ($set_vrbo_listing_cover_photo_request === null || (is_array($set_vrbo_listing_cover_photo_request) && count($set_vrbo_listing_cover_photo_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $set_vrbo_listing_cover_photo_request when calling setBookingListingCoverPhoto'
            );
        }



        $resourcePath = '/v1/channels/booking/listings/{id}/photos/cover';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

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
        if (isset($set_vrbo_listing_cover_photo_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($set_vrbo_listing_cover_photo_request));
            } else {
                $httpBody = $set_vrbo_listing_cover_photo_request;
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
     * Operation updateBookingAvailability
     *
     * Update Booking.com rates/availability
     *
     * @param  \Repull\Model\BookingAvailabilityUpdateRequest $booking_availability_update_request booking_availability_update_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingAvailability'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\UpdateBookingAvailability200Response|\Repull\Model\Error
     * @deprecated
     */
    public function updateBookingAvailability(
        \Repull\Model\BookingAvailabilityUpdateRequest $booking_availability_update_request,
        string $contentType = self::contentTypes['updateBookingAvailability'][0]
    ): \Repull\Model\UpdateBookingAvailability200Response|\Repull\Model\Error
    {
        list($response) = $this->updateBookingAvailabilityWithHttpInfo($booking_availability_update_request, $contentType);
        return $response;
    }

    /**
     * Operation updateBookingAvailabilityWithHttpInfo
     *
     * Update Booking.com rates/availability
     *
     * @param  \Repull\Model\BookingAvailabilityUpdateRequest $booking_availability_update_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingAvailability'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\UpdateBookingAvailability200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     * @deprecated
     */
    public function updateBookingAvailabilityWithHttpInfo(
        \Repull\Model\BookingAvailabilityUpdateRequest $booking_availability_update_request,
        string $contentType = self::contentTypes['updateBookingAvailability'][0]
    ): array
    {
        $request = $this->updateBookingAvailabilityRequest($booking_availability_update_request, $contentType);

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
                        '\Repull\Model\UpdateBookingAvailability200Response',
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
                case 429:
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
                '\Repull\Model\UpdateBookingAvailability200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\UpdateBookingAvailability200Response',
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
                case 429:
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
            }
        
            throw $e;
        }
    }

    /**
     * Operation updateBookingAvailabilityAsync
     *
     * Update Booking.com rates/availability
     *
     * @param  \Repull\Model\BookingAvailabilityUpdateRequest $booking_availability_update_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingAvailability'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     * @deprecated
     */
    public function updateBookingAvailabilityAsync(
        \Repull\Model\BookingAvailabilityUpdateRequest $booking_availability_update_request,
        string $contentType = self::contentTypes['updateBookingAvailability'][0]
    ): PromiseInterface
    {
        return $this->updateBookingAvailabilityAsyncWithHttpInfo($booking_availability_update_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation updateBookingAvailabilityAsyncWithHttpInfo
     *
     * Update Booking.com rates/availability
     *
     * @param  \Repull\Model\BookingAvailabilityUpdateRequest $booking_availability_update_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingAvailability'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     * @deprecated
     */
    public function updateBookingAvailabilityAsyncWithHttpInfo(
        \Repull\Model\BookingAvailabilityUpdateRequest $booking_availability_update_request,
        string $contentType = self::contentTypes['updateBookingAvailability'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\UpdateBookingAvailability200Response';
        $request = $this->updateBookingAvailabilityRequest($booking_availability_update_request, $contentType);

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
     * Create request for operation 'updateBookingAvailability'
     *
     * @param  \Repull\Model\BookingAvailabilityUpdateRequest $booking_availability_update_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingAvailability'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     * @deprecated
     */
    public function updateBookingAvailabilityRequest(
        \Repull\Model\BookingAvailabilityUpdateRequest $booking_availability_update_request,
        string $contentType = self::contentTypes['updateBookingAvailability'][0]
    ): Request
    {

        // verify the required parameter 'booking_availability_update_request' is set
        if ($booking_availability_update_request === null || (is_array($booking_availability_update_request) && count($booking_availability_update_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $booking_availability_update_request when calling updateBookingAvailability'
            );
        }


        $resourcePath = '/v1/channels/booking/availability';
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
        if (isset($booking_availability_update_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($booking_availability_update_request));
            } else {
                $httpBody = $booking_availability_update_request;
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
     * Operation updateBookingCharges
     *
     * Set Booking.com charges
     *
     * @param  \Repull\Model\UpdateBookingChargesRequest $update_booking_charges_request update_booking_charges_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingCharges'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\Error|null
     */
    public function updateBookingCharges(
        \Repull\Model\UpdateBookingChargesRequest $update_booking_charges_request,
        string $contentType = self::contentTypes['updateBookingCharges'][0]
    ): ?\Repull\Model\Error
    {
        list($response) = $this->updateBookingChargesWithHttpInfo($update_booking_charges_request, $contentType);
        return $response;
    }

    /**
     * Operation updateBookingChargesWithHttpInfo
     *
     * Set Booking.com charges
     *
     * @param  \Repull\Model\UpdateBookingChargesRequest $update_booking_charges_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingCharges'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of null, HTTP status code, HTTP response headers (array of strings)
     */
    public function updateBookingChargesWithHttpInfo(
        \Repull\Model\UpdateBookingChargesRequest $update_booking_charges_request,
        string $contentType = self::contentTypes['updateBookingCharges'][0]
    ): array
    {
        $request = $this->updateBookingChargesRequest($update_booking_charges_request, $contentType);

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
     * Operation updateBookingChargesAsync
     *
     * Set Booking.com charges
     *
     * @param  \Repull\Model\UpdateBookingChargesRequest $update_booking_charges_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingCharges'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function updateBookingChargesAsync(
        \Repull\Model\UpdateBookingChargesRequest $update_booking_charges_request,
        string $contentType = self::contentTypes['updateBookingCharges'][0]
    ): PromiseInterface
    {
        return $this->updateBookingChargesAsyncWithHttpInfo($update_booking_charges_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation updateBookingChargesAsyncWithHttpInfo
     *
     * Set Booking.com charges
     *
     * @param  \Repull\Model\UpdateBookingChargesRequest $update_booking_charges_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingCharges'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function updateBookingChargesAsyncWithHttpInfo(
        \Repull\Model\UpdateBookingChargesRequest $update_booking_charges_request,
        string $contentType = self::contentTypes['updateBookingCharges'][0]
    ): PromiseInterface
    {
        $returnType = '';
        $request = $this->updateBookingChargesRequest($update_booking_charges_request, $contentType);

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
     * Create request for operation 'updateBookingCharges'
     *
     * @param  \Repull\Model\UpdateBookingChargesRequest $update_booking_charges_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingCharges'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function updateBookingChargesRequest(
        \Repull\Model\UpdateBookingChargesRequest $update_booking_charges_request,
        string $contentType = self::contentTypes['updateBookingCharges'][0]
    ): Request
    {

        // verify the required parameter 'update_booking_charges_request' is set
        if ($update_booking_charges_request === null || (is_array($update_booking_charges_request) && count($update_booking_charges_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $update_booking_charges_request when calling updateBookingCharges'
            );
        }


        $resourcePath = '/v1/channels/booking/charges';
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
        if (isset($update_booking_charges_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($update_booking_charges_request));
            } else {
                $httpBody = $update_booking_charges_request;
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
     * Operation updateBookingContent
     *
     * Update Booking.com content
     *
     * @param  \Repull\Model\UpdateBookingContentRequest $update_booking_content_request update_booking_content_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingContent'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\Error|null
     */
    public function updateBookingContent(
        \Repull\Model\UpdateBookingContentRequest $update_booking_content_request,
        string $contentType = self::contentTypes['updateBookingContent'][0]
    ): ?\Repull\Model\Error
    {
        list($response) = $this->updateBookingContentWithHttpInfo($update_booking_content_request, $contentType);
        return $response;
    }

    /**
     * Operation updateBookingContentWithHttpInfo
     *
     * Update Booking.com content
     *
     * @param  \Repull\Model\UpdateBookingContentRequest $update_booking_content_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingContent'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of null, HTTP status code, HTTP response headers (array of strings)
     */
    public function updateBookingContentWithHttpInfo(
        \Repull\Model\UpdateBookingContentRequest $update_booking_content_request,
        string $contentType = self::contentTypes['updateBookingContent'][0]
    ): array
    {
        $request = $this->updateBookingContentRequest($update_booking_content_request, $contentType);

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
     * Operation updateBookingContentAsync
     *
     * Update Booking.com content
     *
     * @param  \Repull\Model\UpdateBookingContentRequest $update_booking_content_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingContent'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function updateBookingContentAsync(
        \Repull\Model\UpdateBookingContentRequest $update_booking_content_request,
        string $contentType = self::contentTypes['updateBookingContent'][0]
    ): PromiseInterface
    {
        return $this->updateBookingContentAsyncWithHttpInfo($update_booking_content_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation updateBookingContentAsyncWithHttpInfo
     *
     * Update Booking.com content
     *
     * @param  \Repull\Model\UpdateBookingContentRequest $update_booking_content_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingContent'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function updateBookingContentAsyncWithHttpInfo(
        \Repull\Model\UpdateBookingContentRequest $update_booking_content_request,
        string $contentType = self::contentTypes['updateBookingContent'][0]
    ): PromiseInterface
    {
        $returnType = '';
        $request = $this->updateBookingContentRequest($update_booking_content_request, $contentType);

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
     * Create request for operation 'updateBookingContent'
     *
     * @param  \Repull\Model\UpdateBookingContentRequest $update_booking_content_request (required)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingContent'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function updateBookingContentRequest(
        \Repull\Model\UpdateBookingContentRequest $update_booking_content_request,
        string $contentType = self::contentTypes['updateBookingContent'][0]
    ): Request
    {

        // verify the required parameter 'update_booking_content_request' is set
        if ($update_booking_content_request === null || (is_array($update_booking_content_request) && count($update_booking_content_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $update_booking_content_request when calling updateBookingContent'
            );
        }


        $resourcePath = '/v1/channels/booking/content';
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
        if (isset($update_booking_content_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($update_booking_content_request));
            } else {
                $httpBody = $update_booking_content_request;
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
     * Operation updateBookingHostProfile
     *
     * Set a Booking.com property&#39;s host profile
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The host profile of the Booking.com property this listing is published under. (required)
     * @param  \Repull\Model\BookingHostProfileUpdate $booking_host_profile_update booking_host_profile_update (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. A read without it uses the oldest mapping (the rest are in &#x60;otherHotelIds&#x60;); a write without it is refused with &#x60;409 ambiguous_booking_mapping&#x60;. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingHostProfile'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\BookingHostProfileWriteResponse|\Repull\Model\Error|null
     */
    public function updateBookingHostProfile(
        int $id,
        \Repull\Model\BookingHostProfileUpdate $booking_host_profile_update,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['updateBookingHostProfile'][0]
    ): \Repull\Model\BookingHostProfileWriteResponse|\Repull\Model\Error|null
    {
        list($response) = $this->updateBookingHostProfileWithHttpInfo($id, $booking_host_profile_update, $hotel_id, $contentType);
        return $response;
    }

    /**
     * Operation updateBookingHostProfileWithHttpInfo
     *
     * Set a Booking.com property&#39;s host profile
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The host profile of the Booking.com property this listing is published under. (required)
     * @param  \Repull\Model\BookingHostProfileUpdate $booking_host_profile_update (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. A read without it uses the oldest mapping (the rest are in &#x60;otherHotelIds&#x60;); a write without it is refused with &#x60;409 ambiguous_booking_mapping&#x60;. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingHostProfile'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\BookingHostProfileWriteResponse|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function updateBookingHostProfileWithHttpInfo(
        int $id,
        \Repull\Model\BookingHostProfileUpdate $booking_host_profile_update,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['updateBookingHostProfile'][0]
    ): array
    {
        $request = $this->updateBookingHostProfileRequest($id, $booking_host_profile_update, $hotel_id, $contentType);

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
                        '\Repull\Model\BookingHostProfileWriteResponse',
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
                '\Repull\Model\BookingHostProfileWriteResponse',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\BookingHostProfileWriteResponse',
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
     * Operation updateBookingHostProfileAsync
     *
     * Set a Booking.com property&#39;s host profile
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The host profile of the Booking.com property this listing is published under. (required)
     * @param  \Repull\Model\BookingHostProfileUpdate $booking_host_profile_update (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. A read without it uses the oldest mapping (the rest are in &#x60;otherHotelIds&#x60;); a write without it is refused with &#x60;409 ambiguous_booking_mapping&#x60;. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingHostProfile'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function updateBookingHostProfileAsync(
        int $id,
        \Repull\Model\BookingHostProfileUpdate $booking_host_profile_update,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['updateBookingHostProfile'][0]
    ): PromiseInterface
    {
        return $this->updateBookingHostProfileAsyncWithHttpInfo($id, $booking_host_profile_update, $hotel_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation updateBookingHostProfileAsyncWithHttpInfo
     *
     * Set a Booking.com property&#39;s host profile
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The host profile of the Booking.com property this listing is published under. (required)
     * @param  \Repull\Model\BookingHostProfileUpdate $booking_host_profile_update (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. A read without it uses the oldest mapping (the rest are in &#x60;otherHotelIds&#x60;); a write without it is refused with &#x60;409 ambiguous_booking_mapping&#x60;. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingHostProfile'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function updateBookingHostProfileAsyncWithHttpInfo(
        int $id,
        \Repull\Model\BookingHostProfileUpdate $booking_host_profile_update,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['updateBookingHostProfile'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\BookingHostProfileWriteResponse';
        $request = $this->updateBookingHostProfileRequest($id, $booking_host_profile_update, $hotel_id, $contentType);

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
     * Create request for operation 'updateBookingHostProfile'
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The host profile of the Booking.com property this listing is published under. (required)
     * @param  \Repull\Model\BookingHostProfileUpdate $booking_host_profile_update (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. A read without it uses the oldest mapping (the rest are in &#x60;otherHotelIds&#x60;); a write without it is refused with &#x60;409 ambiguous_booking_mapping&#x60;. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingHostProfile'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function updateBookingHostProfileRequest(
        int $id,
        \Repull\Model\BookingHostProfileUpdate $booking_host_profile_update,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['updateBookingHostProfile'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling updateBookingHostProfile'
            );
        }

        // verify the required parameter 'booking_host_profile_update' is set
        if ($booking_host_profile_update === null || (is_array($booking_host_profile_update) && count($booking_host_profile_update) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $booking_host_profile_update when calling updateBookingHostProfile'
            );
        }



        $resourcePath = '/v1/channels/booking/properties/{id}/host-profile';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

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
        if (isset($booking_host_profile_update)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($booking_host_profile_update));
            } else {
                $httpBody = $booking_host_profile_update;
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
     * Operation updateBookingListingDetails
     *
     * Set the Booking.com room size and floors
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  \Repull\Model\UpdateBookingListingDetailsRequest $update_booking_listing_details_request update_booking_listing_details_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingListingDetails'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\UpdateBookingListingDetails200Response|\Repull\Model\Error
     */
    public function updateBookingListingDetails(
        int $id,
        \Repull\Model\UpdateBookingListingDetailsRequest $update_booking_listing_details_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['updateBookingListingDetails'][0]
    ): \Repull\Model\UpdateBookingListingDetails200Response|\Repull\Model\Error
    {
        list($response) = $this->updateBookingListingDetailsWithHttpInfo($id, $update_booking_listing_details_request, $hotel_id, $contentType);
        return $response;
    }

    /**
     * Operation updateBookingListingDetailsWithHttpInfo
     *
     * Set the Booking.com room size and floors
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  \Repull\Model\UpdateBookingListingDetailsRequest $update_booking_listing_details_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingListingDetails'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\UpdateBookingListingDetails200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function updateBookingListingDetailsWithHttpInfo(
        int $id,
        \Repull\Model\UpdateBookingListingDetailsRequest $update_booking_listing_details_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['updateBookingListingDetails'][0]
    ): array
    {
        $request = $this->updateBookingListingDetailsRequest($id, $update_booking_listing_details_request, $hotel_id, $contentType);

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
                        '\Repull\Model\UpdateBookingListingDetails200Response',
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
                '\Repull\Model\UpdateBookingListingDetails200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\UpdateBookingListingDetails200Response',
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
     * Operation updateBookingListingDetailsAsync
     *
     * Set the Booking.com room size and floors
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  \Repull\Model\UpdateBookingListingDetailsRequest $update_booking_listing_details_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingListingDetails'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function updateBookingListingDetailsAsync(
        int $id,
        \Repull\Model\UpdateBookingListingDetailsRequest $update_booking_listing_details_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['updateBookingListingDetails'][0]
    ): PromiseInterface
    {
        return $this->updateBookingListingDetailsAsyncWithHttpInfo($id, $update_booking_listing_details_request, $hotel_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation updateBookingListingDetailsAsyncWithHttpInfo
     *
     * Set the Booking.com room size and floors
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  \Repull\Model\UpdateBookingListingDetailsRequest $update_booking_listing_details_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingListingDetails'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function updateBookingListingDetailsAsyncWithHttpInfo(
        int $id,
        \Repull\Model\UpdateBookingListingDetailsRequest $update_booking_listing_details_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['updateBookingListingDetails'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\UpdateBookingListingDetails200Response';
        $request = $this->updateBookingListingDetailsRequest($id, $update_booking_listing_details_request, $hotel_id, $contentType);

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
     * Create request for operation 'updateBookingListingDetails'
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  \Repull\Model\UpdateBookingListingDetailsRequest $update_booking_listing_details_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingListingDetails'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function updateBookingListingDetailsRequest(
        int $id,
        \Repull\Model\UpdateBookingListingDetailsRequest $update_booking_listing_details_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['updateBookingListingDetails'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling updateBookingListingDetails'
            );
        }

        // verify the required parameter 'update_booking_listing_details_request' is set
        if ($update_booking_listing_details_request === null || (is_array($update_booking_listing_details_request) && count($update_booking_listing_details_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $update_booking_listing_details_request when calling updateBookingListingDetails'
            );
        }



        $resourcePath = '/v1/channels/booking/listings/{id}/details';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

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
        if (isset($update_booking_listing_details_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($update_booking_listing_details_request));
            } else {
                $httpBody = $update_booking_listing_details_request;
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
     * Operation updateBookingListingPhoto
     *
     * Update a Booking.com photo
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  \Repull\Model\UpdateBookingListingPhotoRequest $update_booking_listing_photo_request update_booking_listing_photo_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingListingPhoto'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\UpdateBookingListingPhoto200Response|\Repull\Model\Error
     */
    public function updateBookingListingPhoto(
        int $id,
        \Repull\Model\UpdateBookingListingPhotoRequest $update_booking_listing_photo_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['updateBookingListingPhoto'][0]
    ): \Repull\Model\UpdateBookingListingPhoto200Response|\Repull\Model\Error
    {
        list($response) = $this->updateBookingListingPhotoWithHttpInfo($id, $update_booking_listing_photo_request, $hotel_id, $contentType);
        return $response;
    }

    /**
     * Operation updateBookingListingPhotoWithHttpInfo
     *
     * Update a Booking.com photo
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  \Repull\Model\UpdateBookingListingPhotoRequest $update_booking_listing_photo_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingListingPhoto'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\UpdateBookingListingPhoto200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function updateBookingListingPhotoWithHttpInfo(
        int $id,
        \Repull\Model\UpdateBookingListingPhotoRequest $update_booking_listing_photo_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['updateBookingListingPhoto'][0]
    ): array
    {
        $request = $this->updateBookingListingPhotoRequest($id, $update_booking_listing_photo_request, $hotel_id, $contentType);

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
                        '\Repull\Model\UpdateBookingListingPhoto200Response',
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
                '\Repull\Model\UpdateBookingListingPhoto200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\UpdateBookingListingPhoto200Response',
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
     * Operation updateBookingListingPhotoAsync
     *
     * Update a Booking.com photo
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  \Repull\Model\UpdateBookingListingPhotoRequest $update_booking_listing_photo_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingListingPhoto'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function updateBookingListingPhotoAsync(
        int $id,
        \Repull\Model\UpdateBookingListingPhotoRequest $update_booking_listing_photo_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['updateBookingListingPhoto'][0]
    ): PromiseInterface
    {
        return $this->updateBookingListingPhotoAsyncWithHttpInfo($id, $update_booking_listing_photo_request, $hotel_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation updateBookingListingPhotoAsyncWithHttpInfo
     *
     * Update a Booking.com photo
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  \Repull\Model\UpdateBookingListingPhotoRequest $update_booking_listing_photo_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingListingPhoto'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function updateBookingListingPhotoAsyncWithHttpInfo(
        int $id,
        \Repull\Model\UpdateBookingListingPhotoRequest $update_booking_listing_photo_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['updateBookingListingPhoto'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\UpdateBookingListingPhoto200Response';
        $request = $this->updateBookingListingPhotoRequest($id, $update_booking_listing_photo_request, $hotel_id, $contentType);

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
     * Create request for operation 'updateBookingListingPhoto'
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  \Repull\Model\UpdateBookingListingPhotoRequest $update_booking_listing_photo_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingListingPhoto'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function updateBookingListingPhotoRequest(
        int $id,
        \Repull\Model\UpdateBookingListingPhotoRequest $update_booking_listing_photo_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['updateBookingListingPhoto'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling updateBookingListingPhoto'
            );
        }

        // verify the required parameter 'update_booking_listing_photo_request' is set
        if ($update_booking_listing_photo_request === null || (is_array($update_booking_listing_photo_request) && count($update_booking_listing_photo_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $update_booking_listing_photo_request when calling updateBookingListingPhoto'
            );
        }



        $resourcePath = '/v1/channels/booking/listings/{id}/photos';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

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
        if (isset($update_booking_listing_photo_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($update_booking_listing_photo_request));
            } else {
                $httpBody = $update_booking_listing_photo_request;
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
     * Operation updateBookingListingPricing
     *
     * Update Booking.com pricing for a listing
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  \Repull\Model\BookingPricingUpdateRequest $booking_pricing_update_request booking_pricing_update_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when this listing is published under more than one property. Omit it and a read uses the oldest mapping (reporting the rest in &#x60;otherHotelIds&#x60;), while a write is refused with &#x60;409 ambiguous_booking_mapping&#x60; rather than guess. &#x60;GET /v1/channels/booking/properties&#x60; lists the valid ids. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingListingPricing'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\BookingPricingUpdateResponse|\Repull\Model\Error
     */
    public function updateBookingListingPricing(
        int $id,
        \Repull\Model\BookingPricingUpdateRequest $booking_pricing_update_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['updateBookingListingPricing'][0]
    ): \Repull\Model\BookingPricingUpdateResponse|\Repull\Model\Error
    {
        list($response) = $this->updateBookingListingPricingWithHttpInfo($id, $booking_pricing_update_request, $hotel_id, $contentType);
        return $response;
    }

    /**
     * Operation updateBookingListingPricingWithHttpInfo
     *
     * Update Booking.com pricing for a listing
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  \Repull\Model\BookingPricingUpdateRequest $booking_pricing_update_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when this listing is published under more than one property. Omit it and a read uses the oldest mapping (reporting the rest in &#x60;otherHotelIds&#x60;), while a write is refused with &#x60;409 ambiguous_booking_mapping&#x60; rather than guess. &#x60;GET /v1/channels/booking/properties&#x60; lists the valid ids. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingListingPricing'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\BookingPricingUpdateResponse|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function updateBookingListingPricingWithHttpInfo(
        int $id,
        \Repull\Model\BookingPricingUpdateRequest $booking_pricing_update_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['updateBookingListingPricing'][0]
    ): array
    {
        $request = $this->updateBookingListingPricingRequest($id, $booking_pricing_update_request, $hotel_id, $contentType);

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
                        '\Repull\Model\BookingPricingUpdateResponse',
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
                case 429:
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
                '\Repull\Model\BookingPricingUpdateResponse',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\BookingPricingUpdateResponse',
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
                case 429:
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
            }
        
            throw $e;
        }
    }

    /**
     * Operation updateBookingListingPricingAsync
     *
     * Update Booking.com pricing for a listing
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  \Repull\Model\BookingPricingUpdateRequest $booking_pricing_update_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when this listing is published under more than one property. Omit it and a read uses the oldest mapping (reporting the rest in &#x60;otherHotelIds&#x60;), while a write is refused with &#x60;409 ambiguous_booking_mapping&#x60; rather than guess. &#x60;GET /v1/channels/booking/properties&#x60; lists the valid ids. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingListingPricing'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function updateBookingListingPricingAsync(
        int $id,
        \Repull\Model\BookingPricingUpdateRequest $booking_pricing_update_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['updateBookingListingPricing'][0]
    ): PromiseInterface
    {
        return $this->updateBookingListingPricingAsyncWithHttpInfo($id, $booking_pricing_update_request, $hotel_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation updateBookingListingPricingAsyncWithHttpInfo
     *
     * Update Booking.com pricing for a listing
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  \Repull\Model\BookingPricingUpdateRequest $booking_pricing_update_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when this listing is published under more than one property. Omit it and a read uses the oldest mapping (reporting the rest in &#x60;otherHotelIds&#x60;), while a write is refused with &#x60;409 ambiguous_booking_mapping&#x60; rather than guess. &#x60;GET /v1/channels/booking/properties&#x60; lists the valid ids. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingListingPricing'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function updateBookingListingPricingAsyncWithHttpInfo(
        int $id,
        \Repull\Model\BookingPricingUpdateRequest $booking_pricing_update_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['updateBookingListingPricing'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\BookingPricingUpdateResponse';
        $request = $this->updateBookingListingPricingRequest($id, $booking_pricing_update_request, $hotel_id, $contentType);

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
     * Create request for operation 'updateBookingListingPricing'
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  \Repull\Model\BookingPricingUpdateRequest $booking_pricing_update_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when this listing is published under more than one property. Omit it and a read uses the oldest mapping (reporting the rest in &#x60;otherHotelIds&#x60;), while a write is refused with &#x60;409 ambiguous_booking_mapping&#x60; rather than guess. &#x60;GET /v1/channels/booking/properties&#x60; lists the valid ids. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingListingPricing'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function updateBookingListingPricingRequest(
        int $id,
        \Repull\Model\BookingPricingUpdateRequest $booking_pricing_update_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['updateBookingListingPricing'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling updateBookingListingPricing'
            );
        }

        // verify the required parameter 'booking_pricing_update_request' is set
        if ($booking_pricing_update_request === null || (is_array($booking_pricing_update_request) && count($booking_pricing_update_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $booking_pricing_update_request when calling updateBookingListingPricing'
            );
        }



        $resourcePath = '/v1/channels/booking/listings/{id}/pricing';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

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
        if (isset($booking_pricing_update_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($booking_pricing_update_request));
            } else {
                $httpBody = $booking_pricing_update_request;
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
     * Operation updateBookingListingRooms
     *
     * Set the Booking.com rooms
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  \Repull\Model\UpdateBookingListingRoomsRequest $update_booking_listing_rooms_request update_booking_listing_rooms_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingListingRooms'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\UpdateBookingListingRooms200Response|\Repull\Model\Error
     */
    public function updateBookingListingRooms(
        int $id,
        \Repull\Model\UpdateBookingListingRoomsRequest $update_booking_listing_rooms_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['updateBookingListingRooms'][0]
    ): \Repull\Model\UpdateBookingListingRooms200Response|\Repull\Model\Error
    {
        list($response) = $this->updateBookingListingRoomsWithHttpInfo($id, $update_booking_listing_rooms_request, $hotel_id, $contentType);
        return $response;
    }

    /**
     * Operation updateBookingListingRoomsWithHttpInfo
     *
     * Set the Booking.com rooms
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  \Repull\Model\UpdateBookingListingRoomsRequest $update_booking_listing_rooms_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingListingRooms'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\UpdateBookingListingRooms200Response|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function updateBookingListingRoomsWithHttpInfo(
        int $id,
        \Repull\Model\UpdateBookingListingRoomsRequest $update_booking_listing_rooms_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['updateBookingListingRooms'][0]
    ): array
    {
        $request = $this->updateBookingListingRoomsRequest($id, $update_booking_listing_rooms_request, $hotel_id, $contentType);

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
                        '\Repull\Model\UpdateBookingListingRooms200Response',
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
                '\Repull\Model\UpdateBookingListingRooms200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\UpdateBookingListingRooms200Response',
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
     * Operation updateBookingListingRoomsAsync
     *
     * Set the Booking.com rooms
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  \Repull\Model\UpdateBookingListingRoomsRequest $update_booking_listing_rooms_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingListingRooms'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function updateBookingListingRoomsAsync(
        int $id,
        \Repull\Model\UpdateBookingListingRoomsRequest $update_booking_listing_rooms_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['updateBookingListingRooms'][0]
    ): PromiseInterface
    {
        return $this->updateBookingListingRoomsAsyncWithHttpInfo($id, $update_booking_listing_rooms_request, $hotel_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation updateBookingListingRoomsAsyncWithHttpInfo
     *
     * Set the Booking.com rooms
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  \Repull\Model\UpdateBookingListingRoomsRequest $update_booking_listing_rooms_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingListingRooms'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function updateBookingListingRoomsAsyncWithHttpInfo(
        int $id,
        \Repull\Model\UpdateBookingListingRoomsRequest $update_booking_listing_rooms_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['updateBookingListingRooms'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\UpdateBookingListingRooms200Response';
        $request = $this->updateBookingListingRoomsRequest($id, $update_booking_listing_rooms_request, $hotel_id, $contentType);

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
     * Create request for operation 'updateBookingListingRooms'
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. The listing&#39;s Booking.com property (and the room it is mapped to). (required)
     * @param  \Repull\Model\UpdateBookingListingRoomsRequest $update_booking_listing_rooms_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. Reads use the oldest mapping without it; writes refuse to guess (&#x60;409 ambiguous_booking_mapping&#x60;). (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['updateBookingListingRooms'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function updateBookingListingRoomsRequest(
        int $id,
        \Repull\Model\UpdateBookingListingRoomsRequest $update_booking_listing_rooms_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['updateBookingListingRooms'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling updateBookingListingRooms'
            );
        }

        // verify the required parameter 'update_booking_listing_rooms_request' is set
        if ($update_booking_listing_rooms_request === null || (is_array($update_booking_listing_rooms_request) && count($update_booking_listing_rooms_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $update_booking_listing_rooms_request when calling updateBookingListingRooms'
            );
        }



        $resourcePath = '/v1/channels/booking/listings/{id}/rooms';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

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
        if (isset($update_booking_listing_rooms_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($update_booking_listing_rooms_request));
            } else {
                $httpBody = $update_booking_listing_rooms_request;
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
     * Operation uploadBookingHostPhoto
     *
     * Upload a Booking.com host photo or company logo
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  \Repull\Model\UploadBookingHostPhotoRequest $upload_booking_host_photo_request upload_booking_host_photo_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['uploadBookingHostPhoto'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\BookingHostPhotoResponse|\Repull\Model\Error|null
     */
    public function uploadBookingHostPhoto(
        int $id,
        \Repull\Model\UploadBookingHostPhotoRequest $upload_booking_host_photo_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['uploadBookingHostPhoto'][0]
    ): \Repull\Model\BookingHostPhotoResponse|\Repull\Model\Error|null
    {
        list($response) = $this->uploadBookingHostPhotoWithHttpInfo($id, $upload_booking_host_photo_request, $hotel_id, $contentType);
        return $response;
    }

    /**
     * Operation uploadBookingHostPhotoWithHttpInfo
     *
     * Upload a Booking.com host photo or company logo
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  \Repull\Model\UploadBookingHostPhotoRequest $upload_booking_host_photo_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['uploadBookingHostPhoto'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\BookingHostPhotoResponse|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function uploadBookingHostPhotoWithHttpInfo(
        int $id,
        \Repull\Model\UploadBookingHostPhotoRequest $upload_booking_host_photo_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['uploadBookingHostPhoto'][0]
    ): array
    {
        $request = $this->uploadBookingHostPhotoRequest($id, $upload_booking_host_photo_request, $hotel_id, $contentType);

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
                        '\Repull\Model\BookingHostPhotoResponse',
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
                '\Repull\Model\BookingHostPhotoResponse',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\BookingHostPhotoResponse',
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
     * Operation uploadBookingHostPhotoAsync
     *
     * Upload a Booking.com host photo or company logo
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  \Repull\Model\UploadBookingHostPhotoRequest $upload_booking_host_photo_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['uploadBookingHostPhoto'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function uploadBookingHostPhotoAsync(
        int $id,
        \Repull\Model\UploadBookingHostPhotoRequest $upload_booking_host_photo_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['uploadBookingHostPhoto'][0]
    ): PromiseInterface
    {
        return $this->uploadBookingHostPhotoAsyncWithHttpInfo($id, $upload_booking_host_photo_request, $hotel_id, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation uploadBookingHostPhotoAsyncWithHttpInfo
     *
     * Upload a Booking.com host photo or company logo
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  \Repull\Model\UploadBookingHostPhotoRequest $upload_booking_host_photo_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['uploadBookingHostPhoto'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function uploadBookingHostPhotoAsyncWithHttpInfo(
        int $id,
        \Repull\Model\UploadBookingHostPhotoRequest $upload_booking_host_photo_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['uploadBookingHostPhoto'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\BookingHostPhotoResponse';
        $request = $this->uploadBookingHostPhotoRequest($id, $upload_booking_host_photo_request, $hotel_id, $contentType);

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
     * Create request for operation 'uploadBookingHostPhoto'
     *
     * @param  int $id Repull listing id — NOT a Booking.com hotel id. (required)
     * @param  \Repull\Model\UploadBookingHostPhotoRequest $upload_booking_host_photo_request (required)
     * @param  string|null $hotel_id Booking.com hotel id, when the listing is published under more than one property. (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['uploadBookingHostPhoto'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function uploadBookingHostPhotoRequest(
        int $id,
        \Repull\Model\UploadBookingHostPhotoRequest $upload_booking_host_photo_request,
        ?string $hotel_id = null,
        string $contentType = self::contentTypes['uploadBookingHostPhoto'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling uploadBookingHostPhoto'
            );
        }

        // verify the required parameter 'upload_booking_host_photo_request' is set
        if ($upload_booking_host_photo_request === null || (is_array($upload_booking_host_photo_request) && count($upload_booking_host_photo_request) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $upload_booking_host_photo_request when calling uploadBookingHostPhoto'
            );
        }



        $resourcePath = '/v1/channels/booking/properties/{id}/host-profile/photo';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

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
        if (isset($upload_booking_host_photo_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($upload_booking_host_photo_request));
            } else {
                $httpBody = $upload_booking_host_photo_request;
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
