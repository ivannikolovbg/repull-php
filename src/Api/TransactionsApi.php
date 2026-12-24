<?php
/**
 * TransactionsApi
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
 * TransactionsApi Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 */
class TransactionsApi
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
        'getTransactionStatement' => [
            'application/json',
        ],
        'listTransactions' => [
            'application/json',
        ],
        'refreshTransactions' => [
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
     * Operation getTransactionStatement
     *
     * Download the original payout statement
     *
     * @param  string $id The payout transaction id (&#x60;transactionId&#x60;). (required)
     * @param  string|null $x_schema Apply a custom or built-in schema to transform the response. Built-in: &#x60;native&#x60; (default), &#x60;calry&#x60;, &#x60;calry-v1&#x60;. Custom: any schema name created via &#x60;POST /v1/schema/custom&#x60;. Unknown / inactive schema names fall back to &#x60;native&#x60;. (optional)
     * @param  string|null $format Statement format. (optional, default to 'pdf')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getTransactionStatement'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \SplFileObject|\Repull\Model\Error
     */
    public function getTransactionStatement(
        string $id,
        ?string $x_schema = null,
        ?string $format = 'pdf',
        string $contentType = self::contentTypes['getTransactionStatement'][0]
    ): \SplFileObject|\Repull\Model\Error
    {
        list($response) = $this->getTransactionStatementWithHttpInfo($id, $x_schema, $format, $contentType);
        return $response;
    }

    /**
     * Operation getTransactionStatementWithHttpInfo
     *
     * Download the original payout statement
     *
     * @param  string $id The payout transaction id (&#x60;transactionId&#x60;). (required)
     * @param  string|null $x_schema Apply a custom or built-in schema to transform the response. Built-in: &#x60;native&#x60; (default), &#x60;calry&#x60;, &#x60;calry-v1&#x60;. Custom: any schema name created via &#x60;POST /v1/schema/custom&#x60;. Unknown / inactive schema names fall back to &#x60;native&#x60;. (optional)
     * @param  string|null $format Statement format. (optional, default to 'pdf')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getTransactionStatement'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \SplFileObject|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function getTransactionStatementWithHttpInfo(
        string $id,
        ?string $x_schema = null,
        ?string $format = 'pdf',
        string $contentType = self::contentTypes['getTransactionStatement'][0]
    ): array
    {
        $request = $this->getTransactionStatementRequest($id, $x_schema, $format, $contentType);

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
                        '\SplFileObject',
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
                '\SplFileObject',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\SplFileObject',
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
     * Operation getTransactionStatementAsync
     *
     * Download the original payout statement
     *
     * @param  string $id The payout transaction id (&#x60;transactionId&#x60;). (required)
     * @param  string|null $x_schema Apply a custom or built-in schema to transform the response. Built-in: &#x60;native&#x60; (default), &#x60;calry&#x60;, &#x60;calry-v1&#x60;. Custom: any schema name created via &#x60;POST /v1/schema/custom&#x60;. Unknown / inactive schema names fall back to &#x60;native&#x60;. (optional)
     * @param  string|null $format Statement format. (optional, default to 'pdf')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getTransactionStatement'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getTransactionStatementAsync(
        string $id,
        ?string $x_schema = null,
        ?string $format = 'pdf',
        string $contentType = self::contentTypes['getTransactionStatement'][0]
    ): PromiseInterface
    {
        return $this->getTransactionStatementAsyncWithHttpInfo($id, $x_schema, $format, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation getTransactionStatementAsyncWithHttpInfo
     *
     * Download the original payout statement
     *
     * @param  string $id The payout transaction id (&#x60;transactionId&#x60;). (required)
     * @param  string|null $x_schema Apply a custom or built-in schema to transform the response. Built-in: &#x60;native&#x60; (default), &#x60;calry&#x60;, &#x60;calry-v1&#x60;. Custom: any schema name created via &#x60;POST /v1/schema/custom&#x60;. Unknown / inactive schema names fall back to &#x60;native&#x60;. (optional)
     * @param  string|null $format Statement format. (optional, default to 'pdf')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getTransactionStatement'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function getTransactionStatementAsyncWithHttpInfo(
        string $id,
        ?string $x_schema = null,
        ?string $format = 'pdf',
        string $contentType = self::contentTypes['getTransactionStatement'][0]
    ): PromiseInterface
    {
        $returnType = '\SplFileObject';
        $request = $this->getTransactionStatementRequest($id, $x_schema, $format, $contentType);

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
     * Create request for operation 'getTransactionStatement'
     *
     * @param  string $id The payout transaction id (&#x60;transactionId&#x60;). (required)
     * @param  string|null $x_schema Apply a custom or built-in schema to transform the response. Built-in: &#x60;native&#x60; (default), &#x60;calry&#x60;, &#x60;calry-v1&#x60;. Custom: any schema name created via &#x60;POST /v1/schema/custom&#x60;. Unknown / inactive schema names fall back to &#x60;native&#x60;. (optional)
     * @param  string|null $format Statement format. (optional, default to 'pdf')
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['getTransactionStatement'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function getTransactionStatementRequest(
        string $id,
        ?string $x_schema = null,
        ?string $format = 'pdf',
        string $contentType = self::contentTypes['getTransactionStatement'][0]
    ): Request
    {

        // verify the required parameter 'id' is set
        if ($id === null || (is_array($id) && count($id) === 0)) {
            throw new InvalidArgumentException(
                'Missing the required parameter $id when calling getTransactionStatement'
            );
        }




        $resourcePath = '/v1/transactions/{id}/statement';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $format,
            'format', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);

        // header params
        if ($x_schema !== null) {
            $headerParams['X-Schema'] = ObjectSerializer::toHeaderValue($x_schema);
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
            ['application/pdf', 'text/csv', 'application/json', ],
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
     * Operation listTransactions
     *
     * List transactions &amp; payments (unified ledger)
     *
     * @param  string|null $platform Filter to one channel: &#x60;airbnb&#x60;, &#x60;booking&#x60; (Booking.com, however connected), &#x60;vrbo&#x60; or &#x60;expedia&#x60;. Omit for all channels. (optional)
     * @param  string|null $account One connected account, &#x60;provider:externalAccountId&#x60; — as in &#x60;account&#x60; on each row: &#x60;airbnb:&lt;host id&gt;&#x60;, &#x60;booking:&lt;hotel id&gt;&#x60;, &#x60;booking_extranet:&lt;account id&gt;&#x60;, &#x60;vrbo:&lt;account id&gt;&#x60;, &#x60;expedia:&lt;property id&gt;&#x60;. Implies its platform. (optional)
     * @param  string|null $account_id The same as &#x60;account&#x60;. A bare id (e.g. an Airbnb host id, as &#x60;/v1/channels/airbnb/transactions&#x60; took it) needs &#x60;platform&#x60;. (optional)
     * @param  \DateTime|null $start_date Inclusive lower bound on the row&#39;s filed date — its payout&#39;s date when settled, its own date otherwise. YYYY-MM-DD. (optional)
     * @param  \DateTime|null $end_date Inclusive upper bound, as &#x60;start_date&#x60;. (optional)
     * @param  string|null $status &#x60;COMPLETED&#x60;, &#x60;RELEASED&#x60; or &#x60;UPCOMING&#x60; (any case). Any other value matches the stored status exactly, as this filter did before. (optional)
     * @param  string|null $type Transaction type, any case — e.g. &#x60;Payout&#x60;, &#x60;Reservation&#x60;, &#x60;Adjustment&#x60;, &#x60;Resolution Payout&#x60;, &#x60;Refund&#x60;, &#x60;Invoice&#x60;. (optional)
     * @param  bool|null $is_payout When &#x60;true&#x60;, only payout rows (money that reached the host); &#x60;false&#x60; leaves them out. (optional)
     * @param  string|null $payout_id One payout: its payout row and every line it paid. (optional)
     * @param  string|null $confirmation_code Every row for one reservation — each installment, adjustment and resolution — by the channel&#39;s confirmation code. (optional)
     * @param  int|null $limit Page size (default 100, max 500). (optional)
     * @param  string|null $cursor Opaque pagination cursor from a previous &#x60;pagination.nextCursor&#x60;. (optional)
     * @param  bool|null $include_total &#x60;false&#x60; skips counting &#x60;pagination.total&#x60;. Default &#x60;true&#x60;. (optional, default to true)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listTransactions'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\ListTransactions200Response|\Repull\Model\Error
     */
    public function listTransactions(
        ?string $platform = null,
        ?string $account = null,
        ?string $account_id = null,
        ?\DateTime $start_date = null,
        ?\DateTime $end_date = null,
        ?string $status = null,
        ?string $type = null,
        ?bool $is_payout = null,
        ?string $payout_id = null,
        ?string $confirmation_code = null,
        ?int $limit = null,
        ?string $cursor = null,
        ?bool $include_total = true,
        string $contentType = self::contentTypes['listTransactions'][0]
    ): \Repull\Model\ListTransactions200Response|\Repull\Model\Error
    {
        list($response) = $this->listTransactionsWithHttpInfo($platform, $account, $account_id, $start_date, $end_date, $status, $type, $is_payout, $payout_id, $confirmation_code, $limit, $cursor, $include_total, $contentType);
        return $response;
    }

    /**
     * Operation listTransactionsWithHttpInfo
     *
     * List transactions &amp; payments (unified ledger)
     *
     * @param  string|null $platform Filter to one channel: &#x60;airbnb&#x60;, &#x60;booking&#x60; (Booking.com, however connected), &#x60;vrbo&#x60; or &#x60;expedia&#x60;. Omit for all channels. (optional)
     * @param  string|null $account One connected account, &#x60;provider:externalAccountId&#x60; — as in &#x60;account&#x60; on each row: &#x60;airbnb:&lt;host id&gt;&#x60;, &#x60;booking:&lt;hotel id&gt;&#x60;, &#x60;booking_extranet:&lt;account id&gt;&#x60;, &#x60;vrbo:&lt;account id&gt;&#x60;, &#x60;expedia:&lt;property id&gt;&#x60;. Implies its platform. (optional)
     * @param  string|null $account_id The same as &#x60;account&#x60;. A bare id (e.g. an Airbnb host id, as &#x60;/v1/channels/airbnb/transactions&#x60; took it) needs &#x60;platform&#x60;. (optional)
     * @param  \DateTime|null $start_date Inclusive lower bound on the row&#39;s filed date — its payout&#39;s date when settled, its own date otherwise. YYYY-MM-DD. (optional)
     * @param  \DateTime|null $end_date Inclusive upper bound, as &#x60;start_date&#x60;. (optional)
     * @param  string|null $status &#x60;COMPLETED&#x60;, &#x60;RELEASED&#x60; or &#x60;UPCOMING&#x60; (any case). Any other value matches the stored status exactly, as this filter did before. (optional)
     * @param  string|null $type Transaction type, any case — e.g. &#x60;Payout&#x60;, &#x60;Reservation&#x60;, &#x60;Adjustment&#x60;, &#x60;Resolution Payout&#x60;, &#x60;Refund&#x60;, &#x60;Invoice&#x60;. (optional)
     * @param  bool|null $is_payout When &#x60;true&#x60;, only payout rows (money that reached the host); &#x60;false&#x60; leaves them out. (optional)
     * @param  string|null $payout_id One payout: its payout row and every line it paid. (optional)
     * @param  string|null $confirmation_code Every row for one reservation — each installment, adjustment and resolution — by the channel&#39;s confirmation code. (optional)
     * @param  int|null $limit Page size (default 100, max 500). (optional)
     * @param  string|null $cursor Opaque pagination cursor from a previous &#x60;pagination.nextCursor&#x60;. (optional)
     * @param  bool|null $include_total &#x60;false&#x60; skips counting &#x60;pagination.total&#x60;. Default &#x60;true&#x60;. (optional, default to true)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listTransactions'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\ListTransactions200Response|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function listTransactionsWithHttpInfo(
        ?string $platform = null,
        ?string $account = null,
        ?string $account_id = null,
        ?\DateTime $start_date = null,
        ?\DateTime $end_date = null,
        ?string $status = null,
        ?string $type = null,
        ?bool $is_payout = null,
        ?string $payout_id = null,
        ?string $confirmation_code = null,
        ?int $limit = null,
        ?string $cursor = null,
        ?bool $include_total = true,
        string $contentType = self::contentTypes['listTransactions'][0]
    ): array
    {
        $request = $this->listTransactionsRequest($platform, $account, $account_id, $start_date, $end_date, $status, $type, $is_payout, $payout_id, $confirmation_code, $limit, $cursor, $include_total, $contentType);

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
                        '\Repull\Model\ListTransactions200Response',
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
                '\Repull\Model\ListTransactions200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\ListTransactions200Response',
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
     * Operation listTransactionsAsync
     *
     * List transactions &amp; payments (unified ledger)
     *
     * @param  string|null $platform Filter to one channel: &#x60;airbnb&#x60;, &#x60;booking&#x60; (Booking.com, however connected), &#x60;vrbo&#x60; or &#x60;expedia&#x60;. Omit for all channels. (optional)
     * @param  string|null $account One connected account, &#x60;provider:externalAccountId&#x60; — as in &#x60;account&#x60; on each row: &#x60;airbnb:&lt;host id&gt;&#x60;, &#x60;booking:&lt;hotel id&gt;&#x60;, &#x60;booking_extranet:&lt;account id&gt;&#x60;, &#x60;vrbo:&lt;account id&gt;&#x60;, &#x60;expedia:&lt;property id&gt;&#x60;. Implies its platform. (optional)
     * @param  string|null $account_id The same as &#x60;account&#x60;. A bare id (e.g. an Airbnb host id, as &#x60;/v1/channels/airbnb/transactions&#x60; took it) needs &#x60;platform&#x60;. (optional)
     * @param  \DateTime|null $start_date Inclusive lower bound on the row&#39;s filed date — its payout&#39;s date when settled, its own date otherwise. YYYY-MM-DD. (optional)
     * @param  \DateTime|null $end_date Inclusive upper bound, as &#x60;start_date&#x60;. (optional)
     * @param  string|null $status &#x60;COMPLETED&#x60;, &#x60;RELEASED&#x60; or &#x60;UPCOMING&#x60; (any case). Any other value matches the stored status exactly, as this filter did before. (optional)
     * @param  string|null $type Transaction type, any case — e.g. &#x60;Payout&#x60;, &#x60;Reservation&#x60;, &#x60;Adjustment&#x60;, &#x60;Resolution Payout&#x60;, &#x60;Refund&#x60;, &#x60;Invoice&#x60;. (optional)
     * @param  bool|null $is_payout When &#x60;true&#x60;, only payout rows (money that reached the host); &#x60;false&#x60; leaves them out. (optional)
     * @param  string|null $payout_id One payout: its payout row and every line it paid. (optional)
     * @param  string|null $confirmation_code Every row for one reservation — each installment, adjustment and resolution — by the channel&#39;s confirmation code. (optional)
     * @param  int|null $limit Page size (default 100, max 500). (optional)
     * @param  string|null $cursor Opaque pagination cursor from a previous &#x60;pagination.nextCursor&#x60;. (optional)
     * @param  bool|null $include_total &#x60;false&#x60; skips counting &#x60;pagination.total&#x60;. Default &#x60;true&#x60;. (optional, default to true)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listTransactions'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function listTransactionsAsync(
        ?string $platform = null,
        ?string $account = null,
        ?string $account_id = null,
        ?\DateTime $start_date = null,
        ?\DateTime $end_date = null,
        ?string $status = null,
        ?string $type = null,
        ?bool $is_payout = null,
        ?string $payout_id = null,
        ?string $confirmation_code = null,
        ?int $limit = null,
        ?string $cursor = null,
        ?bool $include_total = true,
        string $contentType = self::contentTypes['listTransactions'][0]
    ): PromiseInterface
    {
        return $this->listTransactionsAsyncWithHttpInfo($platform, $account, $account_id, $start_date, $end_date, $status, $type, $is_payout, $payout_id, $confirmation_code, $limit, $cursor, $include_total, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation listTransactionsAsyncWithHttpInfo
     *
     * List transactions &amp; payments (unified ledger)
     *
     * @param  string|null $platform Filter to one channel: &#x60;airbnb&#x60;, &#x60;booking&#x60; (Booking.com, however connected), &#x60;vrbo&#x60; or &#x60;expedia&#x60;. Omit for all channels. (optional)
     * @param  string|null $account One connected account, &#x60;provider:externalAccountId&#x60; — as in &#x60;account&#x60; on each row: &#x60;airbnb:&lt;host id&gt;&#x60;, &#x60;booking:&lt;hotel id&gt;&#x60;, &#x60;booking_extranet:&lt;account id&gt;&#x60;, &#x60;vrbo:&lt;account id&gt;&#x60;, &#x60;expedia:&lt;property id&gt;&#x60;. Implies its platform. (optional)
     * @param  string|null $account_id The same as &#x60;account&#x60;. A bare id (e.g. an Airbnb host id, as &#x60;/v1/channels/airbnb/transactions&#x60; took it) needs &#x60;platform&#x60;. (optional)
     * @param  \DateTime|null $start_date Inclusive lower bound on the row&#39;s filed date — its payout&#39;s date when settled, its own date otherwise. YYYY-MM-DD. (optional)
     * @param  \DateTime|null $end_date Inclusive upper bound, as &#x60;start_date&#x60;. (optional)
     * @param  string|null $status &#x60;COMPLETED&#x60;, &#x60;RELEASED&#x60; or &#x60;UPCOMING&#x60; (any case). Any other value matches the stored status exactly, as this filter did before. (optional)
     * @param  string|null $type Transaction type, any case — e.g. &#x60;Payout&#x60;, &#x60;Reservation&#x60;, &#x60;Adjustment&#x60;, &#x60;Resolution Payout&#x60;, &#x60;Refund&#x60;, &#x60;Invoice&#x60;. (optional)
     * @param  bool|null $is_payout When &#x60;true&#x60;, only payout rows (money that reached the host); &#x60;false&#x60; leaves them out. (optional)
     * @param  string|null $payout_id One payout: its payout row and every line it paid. (optional)
     * @param  string|null $confirmation_code Every row for one reservation — each installment, adjustment and resolution — by the channel&#39;s confirmation code. (optional)
     * @param  int|null $limit Page size (default 100, max 500). (optional)
     * @param  string|null $cursor Opaque pagination cursor from a previous &#x60;pagination.nextCursor&#x60;. (optional)
     * @param  bool|null $include_total &#x60;false&#x60; skips counting &#x60;pagination.total&#x60;. Default &#x60;true&#x60;. (optional, default to true)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listTransactions'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function listTransactionsAsyncWithHttpInfo(
        ?string $platform = null,
        ?string $account = null,
        ?string $account_id = null,
        ?\DateTime $start_date = null,
        ?\DateTime $end_date = null,
        ?string $status = null,
        ?string $type = null,
        ?bool $is_payout = null,
        ?string $payout_id = null,
        ?string $confirmation_code = null,
        ?int $limit = null,
        ?string $cursor = null,
        ?bool $include_total = true,
        string $contentType = self::contentTypes['listTransactions'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\ListTransactions200Response';
        $request = $this->listTransactionsRequest($platform, $account, $account_id, $start_date, $end_date, $status, $type, $is_payout, $payout_id, $confirmation_code, $limit, $cursor, $include_total, $contentType);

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
     * Create request for operation 'listTransactions'
     *
     * @param  string|null $platform Filter to one channel: &#x60;airbnb&#x60;, &#x60;booking&#x60; (Booking.com, however connected), &#x60;vrbo&#x60; or &#x60;expedia&#x60;. Omit for all channels. (optional)
     * @param  string|null $account One connected account, &#x60;provider:externalAccountId&#x60; — as in &#x60;account&#x60; on each row: &#x60;airbnb:&lt;host id&gt;&#x60;, &#x60;booking:&lt;hotel id&gt;&#x60;, &#x60;booking_extranet:&lt;account id&gt;&#x60;, &#x60;vrbo:&lt;account id&gt;&#x60;, &#x60;expedia:&lt;property id&gt;&#x60;. Implies its platform. (optional)
     * @param  string|null $account_id The same as &#x60;account&#x60;. A bare id (e.g. an Airbnb host id, as &#x60;/v1/channels/airbnb/transactions&#x60; took it) needs &#x60;platform&#x60;. (optional)
     * @param  \DateTime|null $start_date Inclusive lower bound on the row&#39;s filed date — its payout&#39;s date when settled, its own date otherwise. YYYY-MM-DD. (optional)
     * @param  \DateTime|null $end_date Inclusive upper bound, as &#x60;start_date&#x60;. (optional)
     * @param  string|null $status &#x60;COMPLETED&#x60;, &#x60;RELEASED&#x60; or &#x60;UPCOMING&#x60; (any case). Any other value matches the stored status exactly, as this filter did before. (optional)
     * @param  string|null $type Transaction type, any case — e.g. &#x60;Payout&#x60;, &#x60;Reservation&#x60;, &#x60;Adjustment&#x60;, &#x60;Resolution Payout&#x60;, &#x60;Refund&#x60;, &#x60;Invoice&#x60;. (optional)
     * @param  bool|null $is_payout When &#x60;true&#x60;, only payout rows (money that reached the host); &#x60;false&#x60; leaves them out. (optional)
     * @param  string|null $payout_id One payout: its payout row and every line it paid. (optional)
     * @param  string|null $confirmation_code Every row for one reservation — each installment, adjustment and resolution — by the channel&#39;s confirmation code. (optional)
     * @param  int|null $limit Page size (default 100, max 500). (optional)
     * @param  string|null $cursor Opaque pagination cursor from a previous &#x60;pagination.nextCursor&#x60;. (optional)
     * @param  bool|null $include_total &#x60;false&#x60; skips counting &#x60;pagination.total&#x60;. Default &#x60;true&#x60;. (optional, default to true)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['listTransactions'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function listTransactionsRequest(
        ?string $platform = null,
        ?string $account = null,
        ?string $account_id = null,
        ?\DateTime $start_date = null,
        ?\DateTime $end_date = null,
        ?string $status = null,
        ?string $type = null,
        ?bool $is_payout = null,
        ?string $payout_id = null,
        ?string $confirmation_code = null,
        ?int $limit = null,
        ?string $cursor = null,
        ?bool $include_total = true,
        string $contentType = self::contentTypes['listTransactions'][0]
    ): Request
    {











        if ($limit !== null && $limit > 500) {
            throw new InvalidArgumentException('invalid value for "$limit" when calling TransactionsApi.listTransactions, must be smaller than or equal to 500.');
        }
        if ($limit !== null && $limit < 1) {
            throw new InvalidArgumentException('invalid value for "$limit" when calling TransactionsApi.listTransactions, must be bigger than or equal to 1.');
        }
        



        $resourcePath = '/v1/transactions';
        $formParams = [];
        $queryParams = [];
        $headerParams = [];
        $httpBody = '';
        $multipart = false;

        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $platform,
            'platform', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);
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
            $account_id,
            'account_id', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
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
            $end_date,
            'end_date', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            'date' // openApiFormat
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
            $payout_id,
            'payout_id', // param base name
            'string', // openApiType
            'form', // style
            true, // explode
            false, // required
            null // openApiFormat
        ) ?? []);
        // query params
        $queryParams = array_merge($queryParams, ObjectSerializer::toQueryValue(
            $confirmation_code,
            'confirmation_code', // param base name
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
            $include_total,
            'include_total', // param base name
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
     * Operation refreshTransactions
     *
     * Refresh the transactions ledger from the channels
     *
     * @param  \Repull\Model\RefreshTransactionsRequest|null $refresh_transactions_request refresh_transactions_request (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['refreshTransactions'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return \Repull\Model\RefreshTransactions200Response|\Repull\Model\Error
     */
    public function refreshTransactions(
        ?\Repull\Model\RefreshTransactionsRequest $refresh_transactions_request = null,
        string $contentType = self::contentTypes['refreshTransactions'][0]
    ): \Repull\Model\RefreshTransactions200Response|\Repull\Model\Error
    {
        list($response) = $this->refreshTransactionsWithHttpInfo($refresh_transactions_request, $contentType);
        return $response;
    }

    /**
     * Operation refreshTransactionsWithHttpInfo
     *
     * Refresh the transactions ledger from the channels
     *
     * @param  \Repull\Model\RefreshTransactionsRequest|null $refresh_transactions_request (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['refreshTransactions'] to see the possible values for this operation
     *
     * @throws ApiException on non-2xx response or if the response body is not in the expected format
     * @throws InvalidArgumentException
     * @return array of \Repull\Model\RefreshTransactions200Response|\Repull\Model\Error|\Repull\Model\Error, HTTP status code, HTTP response headers (array of strings)
     */
    public function refreshTransactionsWithHttpInfo(
        ?\Repull\Model\RefreshTransactionsRequest $refresh_transactions_request = null,
        string $contentType = self::contentTypes['refreshTransactions'][0]
    ): array
    {
        $request = $this->refreshTransactionsRequest($refresh_transactions_request, $contentType);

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
                        '\Repull\Model\RefreshTransactions200Response',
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
                '\Repull\Model\RefreshTransactions200Response',
                $request,
                $response,
            );
        } catch (ApiException $e) {
            switch ($e->getCode()) {
                case 200:
                    $data = ObjectSerializer::deserialize(
                        $e->getResponseBody(),
                        '\Repull\Model\RefreshTransactions200Response',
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
     * Operation refreshTransactionsAsync
     *
     * Refresh the transactions ledger from the channels
     *
     * @param  \Repull\Model\RefreshTransactionsRequest|null $refresh_transactions_request (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['refreshTransactions'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function refreshTransactionsAsync(
        ?\Repull\Model\RefreshTransactionsRequest $refresh_transactions_request = null,
        string $contentType = self::contentTypes['refreshTransactions'][0]
    ): PromiseInterface
    {
        return $this->refreshTransactionsAsyncWithHttpInfo($refresh_transactions_request, $contentType)
            ->then(
                function ($response) {
                    return $response[0];
                }
            );
    }

    /**
     * Operation refreshTransactionsAsyncWithHttpInfo
     *
     * Refresh the transactions ledger from the channels
     *
     * @param  \Repull\Model\RefreshTransactionsRequest|null $refresh_transactions_request (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['refreshTransactions'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return PromiseInterface
     */
    public function refreshTransactionsAsyncWithHttpInfo(
        ?\Repull\Model\RefreshTransactionsRequest $refresh_transactions_request = null,
        string $contentType = self::contentTypes['refreshTransactions'][0]
    ): PromiseInterface
    {
        $returnType = '\Repull\Model\RefreshTransactions200Response';
        $request = $this->refreshTransactionsRequest($refresh_transactions_request, $contentType);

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
     * Create request for operation 'refreshTransactions'
     *
     * @param  \Repull\Model\RefreshTransactionsRequest|null $refresh_transactions_request (optional)
     * @param  string $contentType The value for the Content-Type header. Check self::contentTypes['refreshTransactions'] to see the possible values for this operation
     *
     * @throws InvalidArgumentException
     * @return \GuzzleHttp\Psr7\Request
     */
    public function refreshTransactionsRequest(
        ?\Repull\Model\RefreshTransactionsRequest $refresh_transactions_request = null,
        string $contentType = self::contentTypes['refreshTransactions'][0]
    ): Request
    {



        $resourcePath = '/v1/transactions/refresh';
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
        if (isset($refresh_transactions_request)) {
            if (stripos($headers['Content-Type'], 'application/json') !== false) {
                # if Content-Type contains "application/json", json_encode the body
                $httpBody = \GuzzleHttp\Utils::jsonEncode(ObjectSerializer::sanitizeForSerialization($refresh_transactions_request));
            } else {
                $httpBody = $refresh_transactions_request;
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
