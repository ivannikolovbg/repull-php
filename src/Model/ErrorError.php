<?php
/**
 * ErrorError
 *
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

namespace Repull\Model;

use ArrayAccess;
use JsonSerializable;
use InvalidArgumentException;
use ReturnTypeWillChange;
use Repull\ObjectSerializer;

/**
 * ErrorError Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class ErrorError implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'Error_error';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'code' => 'string',
        'message' => 'string',
        'fix' => 'string',
        'docs_url' => 'string',
        'request_id' => 'string',
        'field' => 'string',
        'value_received' => 'mixed',
        'valid_values' => 'string[]',
        'valid_params' => 'string[]',
        'endpoint' => 'string',
        'did_you_mean' => 'string',
        'previous_code' => 'string',
        'listing_ids' => 'string[]',
        'listings' => '\Repull\Model\ErrorErrorListingsInner[]',
        'listing_id' => 'string',
        'airbnb_listing_id' => 'string',
        'sync_category' => 'string',
        'retry_after' => 'int',
        'upstream' => '\Repull\Model\ErrorErrorUpstream',
        'tier' => 'string',
        'scope' => 'string',
        'limit' => 'int',
        'used' => 'int',
        'resets_at' => '\DateTime',
        'spend_cap_usd' => 'float',
        'spent_usd' => 'float',
        'billing_url' => 'string',
        'projected_monthly_requests' => 'int',
        'upgrade' => '\Repull\Model\ErrorErrorUpgrade',
        'credits' => '\Repull\Model\ErrorErrorCredits',
        'support' => '\Repull\Model\ErrorErrorSupport'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'code' => null,
        'message' => null,
        'fix' => null,
        'docs_url' => 'uri',
        'request_id' => null,
        'field' => null,
        'value_received' => null,
        'valid_values' => null,
        'valid_params' => null,
        'endpoint' => null,
        'did_you_mean' => null,
        'previous_code' => null,
        'listing_ids' => null,
        'listings' => null,
        'listing_id' => null,
        'airbnb_listing_id' => null,
        'sync_category' => null,
        'retry_after' => null,
        'upstream' => null,
        'tier' => null,
        'scope' => null,
        'limit' => null,
        'used' => null,
        'resets_at' => 'date-time',
        'spend_cap_usd' => null,
        'spent_usd' => null,
        'billing_url' => 'uri',
        'projected_monthly_requests' => null,
        'upgrade' => null,
        'credits' => null,
        'support' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'code' => false,
        'message' => false,
        'fix' => false,
        'docs_url' => false,
        'request_id' => false,
        'field' => false,
        'value_received' => true,
        'valid_values' => false,
        'valid_params' => false,
        'endpoint' => false,
        'did_you_mean' => false,
        'previous_code' => false,
        'listing_ids' => false,
        'listings' => false,
        'listing_id' => false,
        'airbnb_listing_id' => false,
        'sync_category' => false,
        'retry_after' => false,
        'upstream' => false,
        'tier' => false,
        'scope' => false,
        'limit' => false,
        'used' => false,
        'resets_at' => false,
        'spend_cap_usd' => false,
        'spent_usd' => false,
        'billing_url' => false,
        'projected_monthly_requests' => false,
        'upgrade' => false,
        'credits' => false,
        'support' => false
    ];

    /**
     * If a nullable field gets set to null, insert it here
     *
     * @var array<string, bool>
     */
    protected array $openAPINullablesSetToNull = [];

    /**
     * {@inheritdoc}
     */
    public static function openAPITypes(): array
    {
        return self::$openAPITypes;
    }

    /**
     * {@inheritdoc}
     */
    public static function openAPIFormats(): array
    {
        return self::$openAPIFormats;
    }

    /**
     * Array of nullable properties
     *
     * @return array<string, bool>
     */
    protected static function openAPINullables(): array
    {
        return self::$openAPINullables;
    }

    /**
     * Array of nullable field names deliberately set to null
     *
     * @return array<string, bool>
     */
    private function getOpenAPINullablesSetToNull(): array
    {
        return $this->openAPINullablesSetToNull;
    }

    /**
     * Setter - Array of nullable field names deliberately set to null
     *
     * @param array<string, bool> $openAPINullablesSetToNull
     */
    private function setOpenAPINullablesSetToNull(array $openAPINullablesSetToNull): void
    {
        $this->openAPINullablesSetToNull = $openAPINullablesSetToNull;
    }

    /**
     * {@inheritdoc}
     */
    public static function isNullable(string $property): bool
    {
        return self::openAPINullables()[$property] ?? false;
    }

    /**
     * {@inheritdoc}
     */
    public function isNullableSetToNull(string $property): bool
    {
        return in_array($property, $this->getOpenAPINullablesSetToNull(), true);
    }

    /**
     * Array of attributes where the key is the local name,
     * and the value is the original name
     *
     * @var array<string, string>
     */
    protected static array $attributeMap = [
        'code' => 'code',
        'message' => 'message',
        'fix' => 'fix',
        'docs_url' => 'docs_url',
        'request_id' => 'request_id',
        'field' => 'field',
        'value_received' => 'value_received',
        'valid_values' => 'valid_values',
        'valid_params' => 'validParams',
        'endpoint' => 'endpoint',
        'did_you_mean' => 'did_you_mean',
        'previous_code' => 'previous_code',
        'listing_ids' => 'listing_ids',
        'listings' => 'listings',
        'listing_id' => 'listing_id',
        'airbnb_listing_id' => 'airbnb_listing_id',
        'sync_category' => 'sync_category',
        'retry_after' => 'retry_after',
        'upstream' => 'upstream',
        'tier' => 'tier',
        'scope' => 'scope',
        'limit' => 'limit',
        'used' => 'used',
        'resets_at' => 'resets_at',
        'spend_cap_usd' => 'spend_cap_usd',
        'spent_usd' => 'spent_usd',
        'billing_url' => 'billing_url',
        'projected_monthly_requests' => 'projected_monthly_requests',
        'upgrade' => 'upgrade',
        'credits' => 'credits',
        'support' => 'support'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'code' => 'setCode',
        'message' => 'setMessage',
        'fix' => 'setFix',
        'docs_url' => 'setDocsUrl',
        'request_id' => 'setRequestId',
        'field' => 'setField',
        'value_received' => 'setValueReceived',
        'valid_values' => 'setValidValues',
        'valid_params' => 'setValidParams',
        'endpoint' => 'setEndpoint',
        'did_you_mean' => 'setDidYouMean',
        'previous_code' => 'setPreviousCode',
        'listing_ids' => 'setListingIds',
        'listings' => 'setListings',
        'listing_id' => 'setListingId',
        'airbnb_listing_id' => 'setAirbnbListingId',
        'sync_category' => 'setSyncCategory',
        'retry_after' => 'setRetryAfter',
        'upstream' => 'setUpstream',
        'tier' => 'setTier',
        'scope' => 'setScope',
        'limit' => 'setLimit',
        'used' => 'setUsed',
        'resets_at' => 'setResetsAt',
        'spend_cap_usd' => 'setSpendCapUsd',
        'spent_usd' => 'setSpentUsd',
        'billing_url' => 'setBillingUrl',
        'projected_monthly_requests' => 'setProjectedMonthlyRequests',
        'upgrade' => 'setUpgrade',
        'credits' => 'setCredits',
        'support' => 'setSupport'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'code' => 'getCode',
        'message' => 'getMessage',
        'fix' => 'getFix',
        'docs_url' => 'getDocsUrl',
        'request_id' => 'getRequestId',
        'field' => 'getField',
        'value_received' => 'getValueReceived',
        'valid_values' => 'getValidValues',
        'valid_params' => 'getValidParams',
        'endpoint' => 'getEndpoint',
        'did_you_mean' => 'getDidYouMean',
        'previous_code' => 'getPreviousCode',
        'listing_ids' => 'getListingIds',
        'listings' => 'getListings',
        'listing_id' => 'getListingId',
        'airbnb_listing_id' => 'getAirbnbListingId',
        'sync_category' => 'getSyncCategory',
        'retry_after' => 'getRetryAfter',
        'upstream' => 'getUpstream',
        'tier' => 'getTier',
        'scope' => 'getScope',
        'limit' => 'getLimit',
        'used' => 'getUsed',
        'resets_at' => 'getResetsAt',
        'spend_cap_usd' => 'getSpendCapUsd',
        'spent_usd' => 'getSpentUsd',
        'billing_url' => 'getBillingUrl',
        'projected_monthly_requests' => 'getProjectedMonthlyRequests',
        'upgrade' => 'getUpgrade',
        'credits' => 'getCredits',
        'support' => 'getSupport'
    ];

    /**
     * {@inheritdoc}
     */
    public static function attributeMap(): array
    {
        return self::$attributeMap;
    }

    /**
     * {@inheritdoc}
     */
    public static function setters(): array
    {
        return self::$setters;
    }

    /**
     * {@inheritdoc}
     */
    public static function getters(): array
    {
        return self::$getters;
    }

    /**
     * {@inheritdoc}
     */
    public function getModelName(): string
    {
        return self::$openAPIModelName;
    }


    /**
     * Associative array for storing property values
     *
     * @var array
     */
    protected array $container = [];

    /**
     * Constructor
     *
     * @param array $data Associated array of property values initializing the model
     */
    public function __construct(?array $data = null)
    {
        $this->setIfExists('code', $data ?? [], null);
        $this->setIfExists('message', $data ?? [], null);
        $this->setIfExists('fix', $data ?? [], null);
        $this->setIfExists('docs_url', $data ?? [], null);
        $this->setIfExists('request_id', $data ?? [], null);
        $this->setIfExists('field', $data ?? [], null);
        $this->setIfExists('value_received', $data ?? [], null);
        $this->setIfExists('valid_values', $data ?? [], null);
        $this->setIfExists('valid_params', $data ?? [], null);
        $this->setIfExists('endpoint', $data ?? [], null);
        $this->setIfExists('did_you_mean', $data ?? [], null);
        $this->setIfExists('previous_code', $data ?? [], null);
        $this->setIfExists('listing_ids', $data ?? [], null);
        $this->setIfExists('listings', $data ?? [], null);
        $this->setIfExists('listing_id', $data ?? [], null);
        $this->setIfExists('airbnb_listing_id', $data ?? [], null);
        $this->setIfExists('sync_category', $data ?? [], null);
        $this->setIfExists('retry_after', $data ?? [], null);
        $this->setIfExists('upstream', $data ?? [], null);
        $this->setIfExists('tier', $data ?? [], null);
        $this->setIfExists('scope', $data ?? [], null);
        $this->setIfExists('limit', $data ?? [], null);
        $this->setIfExists('used', $data ?? [], null);
        $this->setIfExists('resets_at', $data ?? [], null);
        $this->setIfExists('spend_cap_usd', $data ?? [], null);
        $this->setIfExists('spent_usd', $data ?? [], null);
        $this->setIfExists('billing_url', $data ?? [], null);
        $this->setIfExists('projected_monthly_requests', $data ?? [], null);
        $this->setIfExists('upgrade', $data ?? [], null);
        $this->setIfExists('credits', $data ?? [], null);
        $this->setIfExists('support', $data ?? [], null);
    }

    /**
     * Sets $this->container[$variableName] to the given data or to the given default Value; if $variableName
     * is nullable and its value is set to null in the $fields array, then mark it as "set to null" in the
     * $this->openAPINullablesSetToNull array
     *
     * @param string $variableName
     * @param array  $fields
     * @param mixed  $defaultValue
     */
    private function setIfExists(string $variableName, array $fields, mixed $defaultValue): void
    {
        if (self::isNullable($variableName) && array_key_exists($variableName, $fields) && is_null($fields[$variableName])) {
            $this->openAPINullablesSetToNull[] = $variableName;
        }

        $this->container[$variableName] = $fields[$variableName] ?? $defaultValue;
    }

    /**
     * {@inheritdoc}
     */
    public function listInvalidProperties(): array
    {
        $invalidProperties = [];

        if ($this->container['code'] === null) {
            $invalidProperties[] = "'code' can't be null";
        }
        if ($this->container['message'] === null) {
            $invalidProperties[] = "'message' can't be null";
        }
        if ($this->container['fix'] === null) {
            $invalidProperties[] = "'fix' can't be null";
        }
        if ($this->container['docs_url'] === null) {
            $invalidProperties[] = "'docs_url' can't be null";
        }
        if ($this->container['request_id'] === null) {
            $invalidProperties[] = "'request_id' can't be null";
        }
        return $invalidProperties;
    }

    /**
     * {@inheritdoc}
     */
    public function valid(): bool
    {
        return count($this->listInvalidProperties()) === 0;
    }


    /**
     * Gets code
     *
     * @return string
     */
    public function getCode(): string
    {
        return $this->container['code'];
    }

    /**
     * Sets code
     *
     * @param string $code Stable machine-parseable error identifier. Match on this for retry logic. Codes are namespaced and never change meaning.
     *
     * @return $this
     */
    public function setCode(string $code): static
    {
        if (is_null($code)) {
            throw new InvalidArgumentException('non-nullable code cannot be null');
        }
        $this->container['code'] = $code;

        return $this;
    }

    /**
     * Gets message
     *
     * @return string
     */
    public function getMessage(): string
    {
        return $this->container['message'];
    }

    /**
     * Sets message
     *
     * @param string $message Human-readable cause. Echoes the offending value when relevant.
     *
     * @return $this
     */
    public function setMessage(string $message): static
    {
        if (is_null($message)) {
            throw new InvalidArgumentException('non-nullable message cannot be null');
        }
        $this->container['message'] = $message;

        return $this;
    }

    /**
     * Gets fix
     *
     * @return string
     */
    public function getFix(): string
    {
        return $this->container['fix'];
    }

    /**
     * Sets fix
     *
     * @param string $fix Exact recovery steps. Surface this verbatim in your UI / agent reasoning trace — it is written to be actionable without further reading.
     *
     * @return $this
     */
    public function setFix(string $fix): static
    {
        if (is_null($fix)) {
            throw new InvalidArgumentException('non-nullable fix cannot be null');
        }
        $this->container['fix'] = $fix;

        return $this;
    }

    /**
     * Gets docs_url
     *
     * @return string
     */
    public function getDocsUrl(): string
    {
        return $this->container['docs_url'];
    }

    /**
     * Sets docs_url
     *
     * @param string $docs_url Canonical write-up for this error code. URL pattern: `https://repull.dev/docs/errors/{code}`.
     *
     * @return $this
     */
    public function setDocsUrl(string $docs_url): static
    {
        if (is_null($docs_url)) {
            throw new InvalidArgumentException('non-nullable docs_url cannot be null');
        }
        $this->container['docs_url'] = $docs_url;

        return $this;
    }

    /**
     * Gets request_id
     *
     * @return string
     */
    public function getRequestId(): string
    {
        return $this->container['request_id'];
    }

    /**
     * Sets request_id
     *
     * @param string $request_id Opaque per-request id. Mirrors the `x-request-id` response header. Capture it before retrying so logs can be correlated.
     *
     * @return $this
     */
    public function setRequestId(string $request_id): static
    {
        if (is_null($request_id)) {
            throw new InvalidArgumentException('non-nullable request_id cannot be null');
        }
        $this->container['request_id'] = $request_id;

        return $this;
    }

    /**
     * Gets field
     *
     * @return string|null
     */
    public function getField(): ?string
    {
        return $this->container['field'];
    }

    /**
     * Sets field
     *
     * @param string|null $field Body field, query param, or path segment the error is about. Present when the error is parameter-specific.
     *
     * @return $this
     */
    public function setField(?string $field): static
    {
        if (is_null($field)) {
            throw new InvalidArgumentException('non-nullable field cannot be null');
        }
        $this->container['field'] = $field;

        return $this;
    }

    /**
     * Gets value_received
     *
     * @return mixed|null
     */
    public function getValueReceived(): mixed
    {
        return $this->container['value_received'];
    }

    /**
     * Sets value_received
     *
     * @param mixed|null $value_received Echo of the offending value (truncated to 200 chars). Useful for debugging — helps callers see what the server actually parsed.
     *
     * @return $this
     */
    public function setValueReceived(mixed $value_received): static
    {
        if (is_null($value_received)) {
            array_push($this->openAPINullablesSetToNull, 'value_received');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('value_received', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['value_received'] = $value_received;

        return $this;
    }

    /**
     * Gets valid_values
     *
     * @return string[]|null
     */
    public function getValidValues(): ?array
    {
        return $this->container['valid_values'];
    }

    /**
     * Sets valid_values
     *
     * @param string[]|null $valid_values Allowed values when the error is enum-related (e.g. unknown `provider`, unknown `status`).
     *
     * @return $this
     */
    public function setValidValues(?array $valid_values): static
    {
        if (is_null($valid_values)) {
            throw new InvalidArgumentException('non-nullable valid_values cannot be null');
        }
        $this->container['valid_values'] = $valid_values;

        return $this;
    }

    /**
     * Gets valid_params
     *
     * @return string[]|null
     */
    public function getValidParams(): ?array
    {
        return $this->container['valid_params'];
    }

    /**
     * Sets valid_params
     *
     * @param string[]|null $valid_params Sorted list of every query param this endpoint accepts. Present on `code: \"unknown_params\"` (HTTP 422) so SDK consumers can self-correct without reading docs.
     *
     * @return $this
     */
    public function setValidParams(?array $valid_params): static
    {
        if (is_null($valid_params)) {
            throw new InvalidArgumentException('non-nullable valid_params cannot be null');
        }
        $this->container['valid_params'] = $valid_params;

        return $this;
    }

    /**
     * Gets endpoint
     *
     * @return string|null
     */
    public function getEndpoint(): ?string
    {
        return $this->container['endpoint'];
    }

    /**
     * Sets endpoint
     *
     * @param string|null $endpoint The endpoint path that produced the error. Present on `code: \"unknown_params\"` so consumers can match validation failures to the operation they invoked.
     *
     * @return $this
     */
    public function setEndpoint(?string $endpoint): static
    {
        if (is_null($endpoint)) {
            throw new InvalidArgumentException('non-nullable endpoint cannot be null');
        }
        $this->container['endpoint'] = $endpoint;

        return $this;
    }

    /**
     * Gets did_you_mean
     *
     * @return string|null
     */
    public function getDidYouMean(): ?string
    {
        return $this->container['did_you_mean'];
    }

    /**
     * Sets did_you_mean
     *
     * @param string|null $did_you_mean Suggestion for typos and near-matches. Present when the server can guess the intent.
     *
     * @return $this
     */
    public function setDidYouMean(?string $did_you_mean): static
    {
        if (is_null($did_you_mean)) {
            throw new InvalidArgumentException('non-nullable did_you_mean cannot be null');
        }
        $this->container['did_you_mean'] = $did_you_mean;

        return $this;
    }

    /**
     * Gets previous_code
     *
     * @return string|null
     * @deprecated
     */
    public function getPreviousCode(): ?string
    {
        return $this->container['previous_code'];
    }

    /**
     * Sets previous_code
     *
     * @param string|null $previous_code The `code` THIS response used to carry, for callers whose branch still matches the old string. A migration aid with a deprecation window — **`code` is canonical, always match on that.**  Present only where an endpoint's classification actually changed, never as a permanent synonym, and it disappears from a response as soon as the canonical code and the old one agree.  The live case: the reviews, messaging, check-in-guide, alteration-answer and Airbnb-pull endpoints used to report EVERY Airbnb failure as `500 airbnb_error`, including refusals Airbnb will repeat forever. They now classify the same way every other Airbnb write does — an Airbnb 4xx is `422 airbnb_rejected` (fix the request), 5xx and timeouts stay `502 airbnb_error` (retry with backoff), and a dead grant is `403 connection_reauth_required`. Those responses carry `previous_code: \"airbnb_error\"`. **Removed in v2** — migrate your branches to `code` before then.
     *
     * @return $this
     * @deprecated
     */
    public function setPreviousCode(?string $previous_code): static
    {
        if (is_null($previous_code)) {
            throw new InvalidArgumentException('non-nullable previous_code cannot be null');
        }
        $this->container['previous_code'] = $previous_code;

        return $this;
    }

    /**
     * Gets listing_ids
     *
     * @return string[]|null
     */
    public function getListingIds(): ?array
    {
        return $this->container['listing_ids'];
    }

    /**
     * Sets listing_ids
     *
     * @param string[]|null $listing_ids Every inactive listing the request involved. Present on `code: \"listing_inactive\"` (HTTP 403) — activate these ids and retry.
     *
     * @return $this
     */
    public function setListingIds(?array $listing_ids): static
    {
        if (is_null($listing_ids)) {
            throw new InvalidArgumentException('non-nullable listing_ids cannot be null');
        }
        $this->container['listing_ids'] = $listing_ids;

        return $this;
    }

    /**
     * Gets listings
     *
     * @return \Repull\Model\ErrorErrorListingsInner[]|null
     */
    public function getListings(): ?array
    {
        return $this->container['listings'];
    }

    /**
     * Sets listings
     *
     * @param \Repull\Model\ErrorErrorListingsInner[]|null $listings The same inactive listings with their names, so you can show the user which ones to activate. Present on `code: \"listing_inactive\"` (HTTP 403). `name` is null only when the request did not resolve it.
     *
     * @return $this
     */
    public function setListings(?array $listings): static
    {
        if (is_null($listings)) {
            throw new InvalidArgumentException('non-nullable listings cannot be null');
        }
        $this->container['listings'] = $listings;

        return $this;
    }

    /**
     * Gets listing_id
     *
     * @return string|null
     */
    public function getListingId(): ?string
    {
        return $this->container['listing_id'];
    }

    /**
     * Sets listing_id
     *
     * @param string|null $listing_id The single Repull listing the error is about. Present on `code: \"listing_not_api_connected\"` (HTTP 403).
     *
     * @return $this
     */
    public function setListingId(?string $listing_id): static
    {
        if (is_null($listing_id)) {
            throw new InvalidArgumentException('non-nullable listing_id cannot be null');
        }
        $this->container['listing_id'] = $listing_id;

        return $this;
    }

    /**
     * Gets airbnb_listing_id
     *
     * @return string|null
     */
    public function getAirbnbListingId(): ?string
    {
        return $this->container['airbnb_listing_id'];
    }

    /**
     * Sets airbnb_listing_id
     *
     * @param string|null $airbnb_listing_id Airbnb's own id for that listing, so the host can find it in Airbnb. Present on `code: \"listing_not_api_connected\"` (HTTP 403).
     *
     * @return $this
     */
    public function setAirbnbListingId(?string $airbnb_listing_id): static
    {
        if (is_null($airbnb_listing_id)) {
            throw new InvalidArgumentException('non-nullable airbnb_listing_id cannot be null');
        }
        $this->container['airbnb_listing_id'] = $airbnb_listing_id;

        return $this;
    }

    /**
     * Gets sync_category
     *
     * @return string|null
     */
    public function getSyncCategory(): ?string
    {
        return $this->container['sync_category'];
    }

    /**
     * Sets sync_category
     *
     * @param string|null $sync_category The listing's current Airbnb API sync category — why the write was refused. Present on `code: \"listing_not_api_connected\"` (HTTP 403).
     *
     * @return $this
     */
    public function setSyncCategory(?string $sync_category): static
    {
        if (is_null($sync_category)) {
            throw new InvalidArgumentException('non-nullable sync_category cannot be null');
        }
        $this->container['sync_category'] = $sync_category;

        return $this;
    }

    /**
     * Gets retry_after
     *
     * @return int|null
     */
    public function getRetryAfter(): ?int
    {
        return $this->container['retry_after'];
    }

    /**
     * Sets retry_after
     *
     * @param int|null $retry_after Seconds the client should wait before retrying. Mirrors the `Retry-After` HTTP header. Present on rate-limit responses and on transient upstream failures that are safe to retry.
     *
     * @return $this
     */
    public function setRetryAfter(?int $retry_after): static
    {
        if (is_null($retry_after)) {
            throw new InvalidArgumentException('non-nullable retry_after cannot be null');
        }
        $this->container['retry_after'] = $retry_after;

        return $this;
    }

    /**
     * Gets upstream
     *
     * @return \Repull\Model\ErrorErrorUpstream|null
     */
    public function getUpstream(): ?\Repull\Model\ErrorErrorUpstream
    {
        return $this->container['upstream'];
    }

    /**
     * Sets upstream
     *
     * @param \Repull\Model\ErrorErrorUpstream|null $upstream upstream
     *
     * @return $this
     */
    public function setUpstream(?\Repull\Model\ErrorErrorUpstream $upstream): static
    {
        if (is_null($upstream)) {
            throw new InvalidArgumentException('non-nullable upstream cannot be null');
        }
        $this->container['upstream'] = $upstream;

        return $this;
    }

    /**
     * Gets tier
     *
     * @return string|null
     */
    public function getTier(): ?string
    {
        return $this->container['tier'];
    }

    /**
     * Sets tier
     *
     * @param string|null $tier The plan the request was counted against. Present on quota refusals (`rate_limit_exceeded`, `daily_limit_exceeded`, `credits_exhausted`) and on `billing_required`.
     *
     * @return $this
     */
    public function setTier(?string $tier): static
    {
        if (is_null($tier)) {
            throw new InvalidArgumentException('non-nullable tier cannot be null');
        }
        $this->container['tier'] = $tier;

        return $this;
    }

    /**
     * Gets scope
     *
     * @return string|null
     */
    public function getScope(): ?string
    {
        return $this->container['scope'];
    }

    /**
     * Sets scope
     *
     * @param string|null $scope Which limit refused the request: `monthly` (the plan's request quota), `daily` (the daily loop guard), the daily AI quota, or `per_api_key` (the per-minute limiter: wait `Retry-After`, nothing else).
     *
     * @return $this
     */
    public function setScope(?string $scope): static
    {
        if (is_null($scope)) {
            throw new InvalidArgumentException('non-nullable scope cannot be null');
        }
        $this->container['scope'] = $scope;

        return $this;
    }

    /**
     * Gets limit
     *
     * @return int|null
     */
    public function getLimit(): ?int
    {
        return $this->container['limit'];
    }

    /**
     * Sets limit
     *
     * @param int|null $limit The limit that was reached. Present on quota refusals.
     *
     * @return $this
     */
    public function setLimit(?int $limit): static
    {
        if (is_null($limit)) {
            throw new InvalidArgumentException('non-nullable limit cannot be null');
        }
        $this->container['limit'] = $limit;

        return $this;
    }

    /**
     * Gets used
     *
     * @return int|null
     */
    public function getUsed(): ?int
    {
        return $this->container['used'];
    }

    /**
     * Sets used
     *
     * @param int|null $used How much of `limit` is used. Present on quota refusals.
     *
     * @return $this
     */
    public function setUsed(?int $used): static
    {
        if (is_null($used)) {
            throw new InvalidArgumentException('non-nullable used cannot be null');
        }
        $this->container['used'] = $used;

        return $this;
    }

    /**
     * Gets resets_at
     *
     * @return \DateTime|null
     */
    public function getResetsAt(): ?\DateTime
    {
        return $this->container['resets_at'];
    }

    /**
     * Sets resets_at
     *
     * @param \DateTime|null $resets_at When the refused quota resets. Present on quota refusals.
     *
     * @return $this
     */
    public function setResetsAt(?\DateTime $resets_at): static
    {
        if (is_null($resets_at)) {
            throw new InvalidArgumentException('non-nullable resets_at cannot be null');
        }
        $this->container['resets_at'] = $resets_at;

        return $this;
    }

    /**
     * Gets spend_cap_usd
     *
     * @return float|null
     */
    public function getSpendCapUsd(): ?float
    {
        return $this->container['spend_cap_usd'];
    }

    /**
     * Sets spend_cap_usd
     *
     * @param float|null $spend_cap_usd Your monthly spend cap in USD. Present on `spend_cap_reached`.
     *
     * @return $this
     */
    public function setSpendCapUsd(?float $spend_cap_usd): static
    {
        if (is_null($spend_cap_usd)) {
            throw new InvalidArgumentException('non-nullable spend_cap_usd cannot be null');
        }
        $this->container['spend_cap_usd'] = $spend_cap_usd;

        return $this;
    }

    /**
     * Gets spent_usd
     *
     * @return float|null
     */
    public function getSpentUsd(): ?float
    {
        return $this->container['spent_usd'];
    }

    /**
     * Sets spent_usd
     *
     * @param float|null $spent_usd Spent this month on requests beyond your plan's quota, in USD. Present on `spend_cap_reached`.
     *
     * @return $this
     */
    public function setSpentUsd(?float $spent_usd): static
    {
        if (is_null($spent_usd)) {
            throw new InvalidArgumentException('non-nullable spent_usd cannot be null');
        }
        $this->container['spent_usd'] = $spent_usd;

        return $this;
    }

    /**
     * Gets billing_url
     *
     * @return string|null
     */
    public function getBillingUrl(): ?string
    {
        return $this->container['billing_url'];
    }

    /**
     * Sets billing_url
     *
     * @param string|null $billing_url Where to pay for the plan: the payment link set for your account, or the dashboard billing page. Present on `billing_required` (HTTP 402).
     *
     * @return $this
     */
    public function setBillingUrl(?string $billing_url): static
    {
        if (is_null($billing_url)) {
            throw new InvalidArgumentException('non-nullable billing_url cannot be null');
        }
        $this->container['billing_url'] = $billing_url;

        return $this;
    }

    /**
     * Gets projected_monthly_requests
     *
     * @return int|null
     */
    public function getProjectedMonthlyRequests(): ?int
    {
        return $this->container['projected_monthly_requests'];
    }

    /**
     * Sets projected_monthly_requests
     *
     * @param int|null $projected_monthly_requests This month's requests extrapolated to the whole month — the usage `upgrade` was sized for. Present with `upgrade`.
     *
     * @return $this
     */
    public function setProjectedMonthlyRequests(?int $projected_monthly_requests): static
    {
        if (is_null($projected_monthly_requests)) {
            throw new InvalidArgumentException('non-nullable projected_monthly_requests cannot be null');
        }
        $this->container['projected_monthly_requests'] = $projected_monthly_requests;

        return $this;
    }

    /**
     * Gets upgrade
     *
     * @return \Repull\Model\ErrorErrorUpgrade|null
     */
    public function getUpgrade(): ?\Repull\Model\ErrorErrorUpgrade
    {
        return $this->container['upgrade'];
    }

    /**
     * Sets upgrade
     *
     * @param \Repull\Model\ErrorErrorUpgrade|null $upgrade upgrade
     *
     * @return $this
     */
    public function setUpgrade(?\Repull\Model\ErrorErrorUpgrade $upgrade): static
    {
        if (is_null($upgrade)) {
            throw new InvalidArgumentException('non-nullable upgrade cannot be null');
        }
        $this->container['upgrade'] = $upgrade;

        return $this;
    }

    /**
     * Gets credits
     *
     * @return \Repull\Model\ErrorErrorCredits|null
     */
    public function getCredits(): ?\Repull\Model\ErrorErrorCredits
    {
        return $this->container['credits'];
    }

    /**
     * Sets credits
     *
     * @param \Repull\Model\ErrorErrorCredits|null $credits credits
     *
     * @return $this
     */
    public function setCredits(?\Repull\Model\ErrorErrorCredits $credits): static
    {
        if (is_null($credits)) {
            throw new InvalidArgumentException('non-nullable credits cannot be null');
        }
        $this->container['credits'] = $credits;

        return $this;
    }

    /**
     * Gets support
     *
     * @return \Repull\Model\ErrorErrorSupport|null
     */
    public function getSupport(): ?\Repull\Model\ErrorErrorSupport
    {
        return $this->container['support'];
    }

    /**
     * Sets support
     *
     * @param \Repull\Model\ErrorErrorSupport|null $support support
     *
     * @return $this
     */
    public function setSupport(?\Repull\Model\ErrorErrorSupport $support): static
    {
        if (is_null($support)) {
            throw new InvalidArgumentException('non-nullable support cannot be null');
        }
        $this->container['support'] = $support;

        return $this;
    }
    /**
     * Returns true if offset exists. False otherwise.
     *
     * @param int|string $offset Offset
     *
     * @return boolean
     */
    public function offsetExists(mixed $offset): bool
    {
        return isset($this->container[$offset]);
    }

    /**
     * Gets offset.
     *
     * @param int|string $offset Offset
     *
     * @return mixed|null
     */
    #[ReturnTypeWillChange]
    public function offsetGet(mixed $offset): mixed
    {
        return $this->container[$offset] ?? null;
    }

    /**
     * Sets value based on offset.
     *
     * @param int|string|null $offset Offset
     * @param mixed    $value  Value to be set
     *
     * @return void
     */
    public function offsetSet(mixed $offset, mixed $value): void
    {
        if (is_null($offset)) {
            $this->container[] = $value;
        } else {
            $this->container[$offset] = $value;
        }
    }

    /**
     * Unsets offset.
     *
     * @param int|string $offset Offset
     *
     * @return void
     */
    public function offsetUnset(mixed $offset): void
    {
        unset($this->container[$offset]);
    }

    /**
     * Serializes the object to a value that can be serialized natively by json_encode().
     * @link https://www.php.net/manual/en/jsonserializable.jsonserialize.php
     *
     * @return mixed Returns data which can be serialized by json_encode(), which is a value
     * of any type other than a resource.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize(): mixed
    {
       return ObjectSerializer::sanitizeForSerialization($this);
    }

    /**
     * Gets the string presentation of the object
     *
     * @return string
     */
    public function __toString(): string
    {
        return json_encode(
            ObjectSerializer::sanitizeForSerialization($this),
            JSON_PRETTY_PRINT
        );
    }

    /**
     * Gets a header-safe presentation of the object
     *
     * @return string
     */
    public function toHeaderValue(): string
    {
        return json_encode(ObjectSerializer::sanitizeForSerialization($this));
    }
}


