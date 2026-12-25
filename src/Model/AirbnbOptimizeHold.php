<?php
/**
 * AirbnbOptimizeHold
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
 * AirbnbOptimizeHold Class Doc Comment
 *
 * @description Nights kept for Airbnb by an opt-in: closed on every other channel while the booking period runs.
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class AirbnbOptimizeHold implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'AirbnbOptimizeHold';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'id' => 'string',
        'listing_id' => 'string',
        'opportunity_id' => 'string',
        'exclusive_channel' => 'string',
        'nights' => '\Repull\Model\AirbnbOptimizePeriod',
        'booking_period' => '\Repull\Model\AirbnbOptimizePeriod',
        'status' => 'string',
        'in_force' => 'bool',
        'release_reason' => 'string',
        'channels' => '\Repull\Model\AirbnbOptimizeHoldChannel[]'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'id' => null,
        'listing_id' => null,
        'opportunity_id' => null,
        'exclusive_channel' => null,
        'nights' => null,
        'booking_period' => null,
        'status' => null,
        'in_force' => null,
        'release_reason' => null,
        'channels' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'id' => false,
        'listing_id' => false,
        'opportunity_id' => true,
        'exclusive_channel' => false,
        'nights' => false,
        'booking_period' => false,
        'status' => false,
        'in_force' => false,
        'release_reason' => true,
        'channels' => false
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
        'id' => 'id',
        'listing_id' => 'listingId',
        'opportunity_id' => 'opportunityId',
        'exclusive_channel' => 'exclusiveChannel',
        'nights' => 'nights',
        'booking_period' => 'bookingPeriod',
        'status' => 'status',
        'in_force' => 'inForce',
        'release_reason' => 'releaseReason',
        'channels' => 'channels'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'id' => 'setId',
        'listing_id' => 'setListingId',
        'opportunity_id' => 'setOpportunityId',
        'exclusive_channel' => 'setExclusiveChannel',
        'nights' => 'setNights',
        'booking_period' => 'setBookingPeriod',
        'status' => 'setStatus',
        'in_force' => 'setInForce',
        'release_reason' => 'setReleaseReason',
        'channels' => 'setChannels'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'id' => 'getId',
        'listing_id' => 'getListingId',
        'opportunity_id' => 'getOpportunityId',
        'exclusive_channel' => 'getExclusiveChannel',
        'nights' => 'getNights',
        'booking_period' => 'getBookingPeriod',
        'status' => 'getStatus',
        'in_force' => 'getInForce',
        'release_reason' => 'getReleaseReason',
        'channels' => 'getChannels'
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

    public const EXCLUSIVE_CHANNEL_AIRBNB = 'airbnb';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_RELEASED = 'released';
    public const RELEASE_REASON_BOOKING_PERIOD_OVER = 'booking_period_over';
    public const RELEASE_REASON_OPTED_OUT = 'opted_out';
    public const RELEASE_REASON_OPPORTUNITY_GONE = 'opportunity_gone';
    public const RELEASE_REASON_OPPORTUNITY_CHANGED = 'opportunity_changed';
    public const RELEASE_REASON_REDECIDED = 'redecided';
    public const RELEASE_REASON_ROLLED_BACK = 'rolled_back';
    public const RELEASE_REASON_OTHER = 'other';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getExclusiveChannelAllowableValues()
    {
        return [
            self::EXCLUSIVE_CHANNEL_AIRBNB,
        ];
    }

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getStatusAllowableValues()
    {
        return [
            self::STATUS_ACTIVE,
            self::STATUS_RELEASED,
        ];
    }

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getReleaseReasonAllowableValues()
    {
        return [
            self::RELEASE_REASON_BOOKING_PERIOD_OVER,
            self::RELEASE_REASON_OPTED_OUT,
            self::RELEASE_REASON_OPPORTUNITY_GONE,
            self::RELEASE_REASON_OPPORTUNITY_CHANGED,
            self::RELEASE_REASON_REDECIDED,
            self::RELEASE_REASON_ROLLED_BACK,
            self::RELEASE_REASON_OTHER,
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
        $this->setIfExists('id', $data ?? [], null);
        $this->setIfExists('listing_id', $data ?? [], null);
        $this->setIfExists('opportunity_id', $data ?? [], null);
        $this->setIfExists('exclusive_channel', $data ?? [], null);
        $this->setIfExists('nights', $data ?? [], null);
        $this->setIfExists('booking_period', $data ?? [], null);
        $this->setIfExists('status', $data ?? [], null);
        $this->setIfExists('in_force', $data ?? [], null);
        $this->setIfExists('release_reason', $data ?? [], null);
        $this->setIfExists('channels', $data ?? [], null);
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

        if ($this->container['id'] === null) {
            $invalidProperties[] = "'id' can't be null";
        }
        if ($this->container['listing_id'] === null) {
            $invalidProperties[] = "'listing_id' can't be null";
        }
        if ($this->container['opportunity_id'] === null && !$this->isNullableSetToNull('opportunity_id')) {
            $invalidProperties[] = "'opportunity_id' is required";
        }
        if ($this->container['exclusive_channel'] === null) {
            $invalidProperties[] = "'exclusive_channel' can't be null";
        }
        $allowedValues = self::getExclusiveChannelAllowableValues();
        if (!is_null($this->container['exclusive_channel']) && !in_array($this->container['exclusive_channel'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'exclusive_channel', must be one of '%s'",
                $this->container['exclusive_channel'],
                implode("', '", $allowedValues)
            );
        }

        if ($this->container['nights'] === null) {
            $invalidProperties[] = "'nights' can't be null";
        }
        if ($this->container['booking_period'] === null) {
            $invalidProperties[] = "'booking_period' can't be null";
        }
        if ($this->container['status'] === null) {
            $invalidProperties[] = "'status' can't be null";
        }
        $allowedValues = self::getStatusAllowableValues();
        if (!is_null($this->container['status']) && !in_array($this->container['status'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'status', must be one of '%s'",
                $this->container['status'],
                implode("', '", $allowedValues)
            );
        }

        if ($this->container['in_force'] === null) {
            $invalidProperties[] = "'in_force' can't be null";
        }
        if ($this->container['release_reason'] === null && !$this->isNullableSetToNull('release_reason')) {
            $invalidProperties[] = "'release_reason' is required";
        }
        $allowedValues = self::getReleaseReasonAllowableValues();
        if (!is_null($this->container['release_reason']) && !in_array($this->container['release_reason'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'release_reason', must be one of '%s'",
                $this->container['release_reason'],
                implode("', '", $allowedValues)
            );
        }

        if ($this->container['channels'] === null) {
            $invalidProperties[] = "'channels' can't be null";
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
     * Gets id
     *
     * @return string
     */
    public function getId(): string
    {
        return $this->container['id'];
    }

    /**
     * Sets id
     *
     * @param string $id id
     *
     * @return $this
     */
    public function setId(string $id): static
    {
        if (is_null($id)) {
            throw new InvalidArgumentException('non-nullable id cannot be null');
        }
        $this->container['id'] = $id;

        return $this;
    }

    /**
     * Gets listing_id
     *
     * @return string
     */
    public function getListingId(): string
    {
        return $this->container['listing_id'];
    }

    /**
     * Sets listing_id
     *
     * @param string $listing_id listing_id
     *
     * @return $this
     */
    public function setListingId(string $listing_id): static
    {
        if (is_null($listing_id)) {
            throw new InvalidArgumentException('non-nullable listing_id cannot be null');
        }
        $this->container['listing_id'] = $listing_id;

        return $this;
    }

    /**
     * Gets opportunity_id
     *
     * @return string|null
     */
    public function getOpportunityId(): ?string
    {
        return $this->container['opportunity_id'];
    }

    /**
     * Sets opportunity_id
     *
     * @param string|null $opportunity_id opportunity_id
     *
     * @return $this
     */
    public function setOpportunityId(?string $opportunity_id): static
    {
        if (is_null($opportunity_id)) {
            array_push($this->openAPINullablesSetToNull, 'opportunity_id');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('opportunity_id', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['opportunity_id'] = $opportunity_id;

        return $this;
    }

    /**
     * Gets exclusive_channel
     *
     * @return string
     */
    public function getExclusiveChannel(): string
    {
        return $this->container['exclusive_channel'];
    }

    /**
     * Sets exclusive_channel
     *
     * @param string $exclusive_channel exclusive_channel
     *
     * @return $this
     */
    public function setExclusiveChannel(string $exclusive_channel): static
    {
        if (is_null($exclusive_channel)) {
            throw new InvalidArgumentException('non-nullable exclusive_channel cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['exclusive_channel'] = $exclusive_channel;

        return $this;
    }

    /**
     * Gets nights
     *
     * @return \Repull\Model\AirbnbOptimizePeriod
     */
    public function getNights(): \Repull\Model\AirbnbOptimizePeriod
    {
        return $this->container['nights'];
    }

    /**
     * Sets nights
     *
     * @param \Repull\Model\AirbnbOptimizePeriod $nights nights
     *
     * @return $this
     */
    public function setNights(\Repull\Model\AirbnbOptimizePeriod $nights): static
    {
        if (is_null($nights)) {
            throw new InvalidArgumentException('non-nullable nights cannot be null');
        }
        $this->container['nights'] = $nights;

        return $this;
    }

    /**
     * Gets booking_period
     *
     * @return \Repull\Model\AirbnbOptimizePeriod
     */
    public function getBookingPeriod(): \Repull\Model\AirbnbOptimizePeriod
    {
        return $this->container['booking_period'];
    }

    /**
     * Sets booking_period
     *
     * @param \Repull\Model\AirbnbOptimizePeriod $booking_period booking_period
     *
     * @return $this
     */
    public function setBookingPeriod(\Repull\Model\AirbnbOptimizePeriod $booking_period): static
    {
        if (is_null($booking_period)) {
            throw new InvalidArgumentException('non-nullable booking_period cannot be null');
        }
        $this->container['booking_period'] = $booking_period;

        return $this;
    }

    /**
     * Gets status
     *
     * @return string
     */
    public function getStatus(): string
    {
        return $this->container['status'];
    }

    /**
     * Sets status
     *
     * @param string $status status
     *
     * @return $this
     */
    public function setStatus(string $status): static
    {
        if (is_null($status)) {
            throw new InvalidArgumentException('non-nullable status cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['status'] = $status;

        return $this;
    }

    /**
     * Gets in_force
     *
     * @return bool
     */
    public function getInForce(): bool
    {
        return $this->container['in_force'];
    }

    /**
     * Sets in_force
     *
     * @param bool $in_force Today (in the listing's timezone) is inside the booking period: the nights are closed on the other channels now.
     *
     * @return $this
     */
    public function setInForce(bool $in_force): static
    {
        if (is_null($in_force)) {
            throw new InvalidArgumentException('non-nullable in_force cannot be null');
        }
        $this->container['in_force'] = $in_force;

        return $this;
    }

    /**
     * Gets release_reason
     *
     * @return string|null
     */
    public function getReleaseReason(): ?string
    {
        return $this->container['release_reason'];
    }

    /**
     * Sets release_reason
     *
     * @param string|null $release_reason Why the hold ended. Null while active.
     *
     * @return $this
     */
    public function setReleaseReason(?string $release_reason): static
    {
        if (is_null($release_reason)) {
            array_push($this->openAPINullablesSetToNull, 'release_reason');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('release_reason', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['release_reason'] = $release_reason;

        return $this;
    }

    /**
     * Gets channels
     *
     * @return \Repull\Model\AirbnbOptimizeHoldChannel[]
     */
    public function getChannels(): array
    {
        return $this->container['channels'];
    }

    /**
     * Sets channels
     *
     * @param \Repull\Model\AirbnbOptimizeHoldChannel[] $channels channels
     *
     * @return $this
     */
    public function setChannels(array $channels): static
    {
        if (is_null($channels)) {
            throw new InvalidArgumentException('non-nullable channels cannot be null');
        }
        $this->container['channels'] = $channels;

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


