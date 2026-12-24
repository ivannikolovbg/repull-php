<?php
/**
 * GetAirbnbCheckoutGuide200Response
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
 * GetAirbnbCheckoutGuide200Response Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class GetAirbnbCheckoutGuide200Response implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'get_airbnb_checkout_guide_200_response';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'content_review' => '\Repull\Model\GetAirbnbCheckoutGuide200ResponseContentReview',
        'requests_before_checkout' => 'string',
        'lock_up' => '\Repull\Model\GetAirbnbCheckoutGuide200ResponseLockUp',
        'requests_source' => 'string',
        'requests_synced_at' => '\DateTime',
        'data' => '\Repull\Model\GetAirbnbCheckoutGuide200ResponseDataInner[]',
        'data_freshness' => '\Repull\Model\AirbnbDataFreshness',
        'import_notice' => '\Repull\Model\ImportNotice'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'content_review' => null,
        'requests_before_checkout' => null,
        'lock_up' => null,
        'requests_source' => null,
        'requests_synced_at' => 'date-time',
        'data' => null,
        'data_freshness' => null,
        'import_notice' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'content_review' => true,
        'requests_before_checkout' => true,
        'lock_up' => false,
        'requests_source' => false,
        'requests_synced_at' => true,
        'data' => false,
        'data_freshness' => false,
        'import_notice' => false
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
        'content_review' => 'contentReview',
        'requests_before_checkout' => 'requestsBeforeCheckout',
        'lock_up' => 'lockUp',
        'requests_source' => 'requestsSource',
        'requests_synced_at' => 'requestsSyncedAt',
        'data' => 'data',
        'data_freshness' => 'dataFreshness',
        'import_notice' => 'importNotice'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'content_review' => 'setContentReview',
        'requests_before_checkout' => 'setRequestsBeforeCheckout',
        'lock_up' => 'setLockUp',
        'requests_source' => 'setRequestsSource',
        'requests_synced_at' => 'setRequestsSyncedAt',
        'data' => 'setData',
        'data_freshness' => 'setDataFreshness',
        'import_notice' => 'setImportNotice'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'content_review' => 'getContentReview',
        'requests_before_checkout' => 'getRequestsBeforeCheckout',
        'lock_up' => 'getLockUp',
        'requests_source' => 'getRequestsSource',
        'requests_synced_at' => 'getRequestsSyncedAt',
        'data' => 'getData',
        'data_freshness' => 'getDataFreshness',
        'import_notice' => 'getImportNotice'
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

    public const REQUESTS_SOURCE_AIRBNB = 'airbnb';
    public const REQUESTS_SOURCE_LEGACY_SYNC = 'legacy_sync';
    public const REQUESTS_SOURCE_NONE = 'none';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getRequestsSourceAllowableValues()
    {
        return [
            self::REQUESTS_SOURCE_AIRBNB,
            self::REQUESTS_SOURCE_LEGACY_SYNC,
            self::REQUESTS_SOURCE_NONE,
        ];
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
        $this->setIfExists('content_review', $data ?? [], null);
        $this->setIfExists('requests_before_checkout', $data ?? [], null);
        $this->setIfExists('lock_up', $data ?? [], null);
        $this->setIfExists('requests_source', $data ?? [], null);
        $this->setIfExists('requests_synced_at', $data ?? [], null);
        $this->setIfExists('data', $data ?? [], null);
        $this->setIfExists('data_freshness', $data ?? [], null);
        $this->setIfExists('import_notice', $data ?? [], null);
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

        $allowedValues = self::getRequestsSourceAllowableValues();
        if (!is_null($this->container['requests_source']) && !in_array($this->container['requests_source'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'requests_source', must be one of '%s'",
                $this->container['requests_source'],
                implode("', '", $allowedValues)
            );
        }

        if ($this->container['data'] === null) {
            $invalidProperties[] = "'data' can't be null";
        }
        if ($this->container['data_freshness'] === null) {
            $invalidProperties[] = "'data_freshness' can't be null";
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
     * Gets content_review
     *
     * @return \Repull\Model\GetAirbnbCheckoutGuide200ResponseContentReview|null
     */
    public function getContentReview(): ?\Repull\Model\GetAirbnbCheckoutGuide200ResponseContentReview
    {
        return $this->container['content_review'];
    }

    /**
     * Sets content_review
     *
     * @param \Repull\Model\GetAirbnbCheckoutGuide200ResponseContentReview|null $content_review content_review
     *
     * @return $this
     */
    public function setContentReview(?\Repull\Model\GetAirbnbCheckoutGuide200ResponseContentReview $content_review): static
    {
        if (is_null($content_review)) {
            array_push($this->openAPINullablesSetToNull, 'content_review');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('content_review', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['content_review'] = $content_review;

        return $this;
    }

    /**
     * Gets requests_before_checkout
     *
     * @return string|null
     */
    public function getRequestsBeforeCheckout(): ?string
    {
        return $this->container['requests_before_checkout'];
    }

    /**
     * Sets requests_before_checkout
     *
     * @param string|null $requests_before_checkout What the guest is asked to do before leaving, as one text. `null` when empty.
     *
     * @return $this
     */
    public function setRequestsBeforeCheckout(?string $requests_before_checkout): static
    {
        if (is_null($requests_before_checkout)) {
            array_push($this->openAPINullablesSetToNull, 'requests_before_checkout');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('requests_before_checkout', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['requests_before_checkout'] = $requests_before_checkout;

        return $this;
    }

    /**
     * Gets lock_up
     *
     * @return \Repull\Model\GetAirbnbCheckoutGuide200ResponseLockUp|null
     */
    public function getLockUp(): ?\Repull\Model\GetAirbnbCheckoutGuide200ResponseLockUp
    {
        return $this->container['lock_up'];
    }

    /**
     * Sets lock_up
     *
     * @param \Repull\Model\GetAirbnbCheckoutGuide200ResponseLockUp|null $lock_up lock_up
     *
     * @return $this
     */
    public function setLockUp(?\Repull\Model\GetAirbnbCheckoutGuide200ResponseLockUp $lock_up): static
    {
        if (is_null($lock_up)) {
            throw new InvalidArgumentException('non-nullable lock_up cannot be null');
        }
        $this->container['lock_up'] = $lock_up;

        return $this;
    }

    /**
     * Gets requests_source
     *
     * @return string|null
     */
    public function getRequestsSource(): ?string
    {
        return $this->container['requests_source'];
    }

    /**
     * Sets requests_source
     *
     * @param string|null $requests_source Where the request fields come from: `airbnb` = Repull's copy of Airbnb's current read (see `requestsSyncedAt`); `legacy_sync` = the listing has not been read on Airbnb's newer API yet, so the values come from the older sync (it has no local rules or quiet hours); `none` = no data yet. `?source=live` reads Airbnb now.
     *
     * @return $this
     */
    public function setRequestsSource(?string $requests_source): static
    {
        if (is_null($requests_source)) {
            throw new InvalidArgumentException('non-nullable requests_source cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['requests_source'] = $requests_source;

        return $this;
    }

    /**
     * Gets requests_synced_at
     *
     * @return \DateTime|null
     */
    public function getRequestsSyncedAt(): ?\DateTime
    {
        return $this->container['requests_synced_at'];
    }

    /**
     * Sets requests_synced_at
     *
     * @param \DateTime|null $requests_synced_at When Repull last read these fields from Airbnb.
     *
     * @return $this
     */
    public function setRequestsSyncedAt(?\DateTime $requests_synced_at): static
    {
        if (is_null($requests_synced_at)) {
            array_push($this->openAPINullablesSetToNull, 'requests_synced_at');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('requests_synced_at', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['requests_synced_at'] = $requests_synced_at;

        return $this;
    }

    /**
     * Gets data
     *
     * @return \Repull\Model\GetAirbnbCheckoutGuide200ResponseDataInner[]
     */
    public function getData(): array
    {
        return $this->container['data'];
    }

    /**
     * Sets data
     *
     * @param \Repull\Model\GetAirbnbCheckoutGuide200ResponseDataInner[] $data data
     *
     * @return $this
     */
    public function setData(array $data): static
    {
        if (is_null($data)) {
            throw new InvalidArgumentException('non-nullable data cannot be null');
        }
        $this->container['data'] = $data;

        return $this;
    }

    /**
     * Gets data_freshness
     *
     * @return \Repull\Model\AirbnbDataFreshness
     */
    public function getDataFreshness(): \Repull\Model\AirbnbDataFreshness
    {
        return $this->container['data_freshness'];
    }

    /**
     * Sets data_freshness
     *
     * @param \Repull\Model\AirbnbDataFreshness $data_freshness data_freshness
     *
     * @return $this
     */
    public function setDataFreshness(\Repull\Model\AirbnbDataFreshness $data_freshness): static
    {
        if (is_null($data_freshness)) {
            throw new InvalidArgumentException('non-nullable data_freshness cannot be null');
        }
        $this->container['data_freshness'] = $data_freshness;

        return $this;
    }

    /**
     * Gets import_notice
     *
     * @return \Repull\Model\ImportNotice|null
     */
    public function getImportNotice(): ?\Repull\Model\ImportNotice
    {
        return $this->container['import_notice'];
    }

    /**
     * Sets import_notice
     *
     * @param \Repull\Model\ImportNotice|null $import_notice import_notice
     *
     * @return $this
     */
    public function setImportNotice(?\Repull\Model\ImportNotice $import_notice): static
    {
        if (is_null($import_notice)) {
            throw new InvalidArgumentException('non-nullable import_notice cannot be null');
        }
        $this->container['import_notice'] = $import_notice;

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


