<?php
/**
 * BatchUpdateAvailabilityRequest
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
 * BatchUpdateAvailabilityRequest Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class BatchUpdateAvailabilityRequest implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'batchUpdateAvailability_request';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'available' => 'bool',
        'price' => 'float',
        'min_nights' => 'int',
        'max_nights' => 'int',
        'closed_to_arrival' => 'bool',
        'closed_to_departure' => 'bool',
        'available_units' => 'int',
        'dates' => '\DateTime[]',
        'property_ids' => 'int[]',
        'channels' => 'string[]',
        'operations' => '\Repull\Model\ChannelScopedAvailabilityChange[]',
        'start_date' => '\DateTime',
        'end_date' => '\DateTime',
        'busy_subtype' => 'string',
        'notes' => 'string',
        'items' => '\Repull\Model\RatePlanAvailabilityBatchWriteRequestItemsInner[]',
        'verify' => 'bool'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'available' => null,
        'price' => null,
        'min_nights' => null,
        'max_nights' => null,
        'closed_to_arrival' => null,
        'closed_to_departure' => null,
        'available_units' => null,
        'dates' => 'date',
        'property_ids' => null,
        'channels' => null,
        'operations' => null,
        'start_date' => 'date',
        'end_date' => 'date',
        'busy_subtype' => null,
        'notes' => null,
        'items' => null,
        'verify' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'available' => false,
        'price' => false,
        'min_nights' => false,
        'max_nights' => false,
        'closed_to_arrival' => false,
        'closed_to_departure' => false,
        'available_units' => false,
        'dates' => false,
        'property_ids' => false,
        'channels' => false,
        'operations' => false,
        'start_date' => false,
        'end_date' => false,
        'busy_subtype' => false,
        'notes' => false,
        'items' => false,
        'verify' => false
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
        'available' => 'available',
        'price' => 'price',
        'min_nights' => 'minNights',
        'max_nights' => 'maxNights',
        'closed_to_arrival' => 'closedToArrival',
        'closed_to_departure' => 'closedToDeparture',
        'available_units' => 'availableUnits',
        'dates' => 'dates',
        'property_ids' => 'propertyIds',
        'channels' => 'channels',
        'operations' => 'operations',
        'start_date' => 'startDate',
        'end_date' => 'endDate',
        'busy_subtype' => 'busySubtype',
        'notes' => 'notes',
        'items' => 'items',
        'verify' => 'verify'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'available' => 'setAvailable',
        'price' => 'setPrice',
        'min_nights' => 'setMinNights',
        'max_nights' => 'setMaxNights',
        'closed_to_arrival' => 'setClosedToArrival',
        'closed_to_departure' => 'setClosedToDeparture',
        'available_units' => 'setAvailableUnits',
        'dates' => 'setDates',
        'property_ids' => 'setPropertyIds',
        'channels' => 'setChannels',
        'operations' => 'setOperations',
        'start_date' => 'setStartDate',
        'end_date' => 'setEndDate',
        'busy_subtype' => 'setBusySubtype',
        'notes' => 'setNotes',
        'items' => 'setItems',
        'verify' => 'setVerify'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'available' => 'getAvailable',
        'price' => 'getPrice',
        'min_nights' => 'getMinNights',
        'max_nights' => 'getMaxNights',
        'closed_to_arrival' => 'getClosedToArrival',
        'closed_to_departure' => 'getClosedToDeparture',
        'available_units' => 'getAvailableUnits',
        'dates' => 'getDates',
        'property_ids' => 'getPropertyIds',
        'channels' => 'getChannels',
        'operations' => 'getOperations',
        'start_date' => 'getStartDate',
        'end_date' => 'getEndDate',
        'busy_subtype' => 'getBusySubtype',
        'notes' => 'getNotes',
        'items' => 'getItems',
        'verify' => 'getVerify'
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

    public const CHANNELS_AIRBNB = 'airbnb';
    public const CHANNELS_BOOKING = 'booking';
    public const CHANNELS_VRBO = 'vrbo';
    public const CHANNELS_EXPEDIA = 'expedia';
    public const CHANNELS_TIKET = 'tiket';
    public const BUSY_SUBTYPE_BLOCKED_BY_HOST = 'BLOCKED_BY_HOST';
    public const BUSY_SUBTYPE_OUTSIDE_RESERVATION = 'OUTSIDE_RESERVATION';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getChannelsAllowableValues()
    {
        return [
            self::CHANNELS_AIRBNB,
            self::CHANNELS_BOOKING,
            self::CHANNELS_VRBO,
            self::CHANNELS_EXPEDIA,
            self::CHANNELS_TIKET,
        ];
    }

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getBusySubtypeAllowableValues()
    {
        return [
            self::BUSY_SUBTYPE_BLOCKED_BY_HOST,
            self::BUSY_SUBTYPE_OUTSIDE_RESERVATION,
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
        $this->setIfExists('available', $data ?? [], null);
        $this->setIfExists('price', $data ?? [], null);
        $this->setIfExists('min_nights', $data ?? [], null);
        $this->setIfExists('max_nights', $data ?? [], null);
        $this->setIfExists('closed_to_arrival', $data ?? [], null);
        $this->setIfExists('closed_to_departure', $data ?? [], null);
        $this->setIfExists('available_units', $data ?? [], null);
        $this->setIfExists('dates', $data ?? [], null);
        $this->setIfExists('property_ids', $data ?? [], null);
        $this->setIfExists('channels', $data ?? [], null);
        $this->setIfExists('operations', $data ?? [], null);
        $this->setIfExists('start_date', $data ?? [], null);
        $this->setIfExists('end_date', $data ?? [], null);
        $this->setIfExists('busy_subtype', $data ?? [], null);
        $this->setIfExists('notes', $data ?? [], null);
        $this->setIfExists('items', $data ?? [], null);
        $this->setIfExists('verify', $data ?? [], true);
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

        if (!is_null($this->container['min_nights']) && ($this->container['min_nights'] < 1)) {
            $invalidProperties[] = "invalid value for 'min_nights', must be bigger than or equal to 1.";
        }

        if (!is_null($this->container['max_nights']) && ($this->container['max_nights'] < 1)) {
            $invalidProperties[] = "invalid value for 'max_nights', must be bigger than or equal to 1.";
        }

        if (!is_null($this->container['available_units']) && ($this->container['available_units'] < 0)) {
            $invalidProperties[] = "invalid value for 'available_units', must be bigger than or equal to 0.";
        }

        if ($this->container['dates'] === null) {
            $invalidProperties[] = "'dates' can't be null";
        }
        if ((count($this->container['dates']) > 731)) {
            $invalidProperties[] = "invalid value for 'dates', number of items must be less than or equal to 731.";
        }

        if ($this->container['property_ids'] === null) {
            $invalidProperties[] = "'property_ids' can't be null";
        }
        if ((count($this->container['property_ids']) > 500)) {
            $invalidProperties[] = "invalid value for 'property_ids', number of items must be less than or equal to 500.";
        }

        $allowedValues = self::getBusySubtypeAllowableValues();
        if (!is_null($this->container['busy_subtype']) && !in_array($this->container['busy_subtype'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'busy_subtype', must be one of '%s'",
                $this->container['busy_subtype'],
                implode("', '", $allowedValues)
            );
        }

        if ($this->container['items'] === null) {
            $invalidProperties[] = "'items' can't be null";
        }
        if ((count($this->container['items']) > 500)) {
            $invalidProperties[] = "invalid value for 'items', number of items must be less than or equal to 500.";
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
     * Gets available
     *
     * @return bool|null
     */
    public function getAvailable(): ?bool
    {
        return $this->container['available'];
    }

    /**
     * Sets available
     *
     * @param bool|null $available Block or unblock the dates.
     *
     * @return $this
     */
    public function setAvailable(?bool $available): static
    {
        if (is_null($available)) {
            throw new InvalidArgumentException('non-nullable available cannot be null');
        }
        $this->container['available'] = $available;

        return $this;
    }

    /**
     * Gets price
     *
     * @return float|null
     */
    public function getPrice(): ?float
    {
        return $this->container['price'];
    }

    /**
     * Sets price
     *
     * @param float|null $price Nightly base price.
     *
     * @return $this
     */
    public function setPrice(?float $price): static
    {
        if (is_null($price)) {
            throw new InvalidArgumentException('non-nullable price cannot be null');
        }
        $this->container['price'] = $price;

        return $this;
    }

    /**
     * Gets min_nights
     *
     * @return int|null
     */
    public function getMinNights(): ?int
    {
        return $this->container['min_nights'];
    }

    /**
     * Sets min_nights
     *
     * @param int|null $min_nights min_nights
     *
     * @return $this
     */
    public function setMinNights(?int $min_nights): static
    {
        if (is_null($min_nights)) {
            throw new InvalidArgumentException('non-nullable min_nights cannot be null');
        }

        if (($min_nights < 1)) {
            throw new InvalidArgumentException('invalid value for $min_nights when calling BatchUpdateAvailabilityRequest., must be bigger than or equal to 1.');
        }

        $this->container['min_nights'] = $min_nights;

        return $this;
    }

    /**
     * Gets max_nights
     *
     * @return int|null
     */
    public function getMaxNights(): ?int
    {
        return $this->container['max_nights'];
    }

    /**
     * Sets max_nights
     *
     * @param int|null $max_nights Maximum stay for an arrival on these dates. Sent to Airbnb and Booking.com. Vrbo has no per-date maximum stay, so it is not sent there.
     *
     * @return $this
     */
    public function setMaxNights(?int $max_nights): static
    {
        if (is_null($max_nights)) {
            throw new InvalidArgumentException('non-nullable max_nights cannot be null');
        }

        if (($max_nights < 1)) {
            throw new InvalidArgumentException('invalid value for $max_nights when calling BatchUpdateAvailabilityRequest., must be bigger than or equal to 1.');
        }

        $this->container['max_nights'] = $max_nights;

        return $this;
    }

    /**
     * Gets closed_to_arrival
     *
     * @return bool|null
     */
    public function getClosedToArrival(): ?bool
    {
        return $this->container['closed_to_arrival'];
    }

    /**
     * Sets closed_to_arrival
     *
     * @param bool|null $closed_to_arrival No check-in on these dates (`true`), or check-in allowed again (`false`). Sent to Airbnb, Booking.com and Vrbo. Leaving it out keeps the current value.
     *
     * @return $this
     */
    public function setClosedToArrival(?bool $closed_to_arrival): static
    {
        if (is_null($closed_to_arrival)) {
            throw new InvalidArgumentException('non-nullable closed_to_arrival cannot be null');
        }
        $this->container['closed_to_arrival'] = $closed_to_arrival;

        return $this;
    }

    /**
     * Gets closed_to_departure
     *
     * @return bool|null
     */
    public function getClosedToDeparture(): ?bool
    {
        return $this->container['closed_to_departure'];
    }

    /**
     * Sets closed_to_departure
     *
     * @param bool|null $closed_to_departure No check-out on these dates (`true`), or check-out allowed again (`false`). Sent to Airbnb, Booking.com and Vrbo. Leaving it out keeps the current value.
     *
     * @return $this
     */
    public function setClosedToDeparture(?bool $closed_to_departure): static
    {
        if (is_null($closed_to_departure)) {
            throw new InvalidArgumentException('non-nullable closed_to_departure cannot be null');
        }
        $this->container['closed_to_departure'] = $closed_to_departure;

        return $this;
    }

    /**
     * Gets available_units
     *
     * @return int|null
     */
    public function getAvailableUnits(): ?int
    {
        return $this->container['available_units'];
    }

    /**
     * Sets available_units
     *
     * @param int|null $available_units Rooms to sell on these dates, for a listing that sells several identical rooms (`unitCount` > 1, e.g. a Booking.com room type or an Airbnb multi-unit listing). Up to the listing's `unitCount`. Refused with `409 managed_by_pms` on a hotel PMS room type (Cloudbeds, Mews) — its PMS owns the room count — and with `409 invalid_state` above 1 on a listing whose units only Airbnb counts until multi-unit is turned on (`PATCH /v1/listings/{id}` `unitCount`). `capabilities.inventory.unitsToSell` on `GET /v1/listings/{id}` says whether it is writable.
     *
     * @return $this
     */
    public function setAvailableUnits(?int $available_units): static
    {
        if (is_null($available_units)) {
            throw new InvalidArgumentException('non-nullable available_units cannot be null');
        }

        if (($available_units < 0)) {
            throw new InvalidArgumentException('invalid value for $available_units when calling BatchUpdateAvailabilityRequest., must be bigger than or equal to 0.');
        }

        $this->container['available_units'] = $available_units;

        return $this;
    }

    /**
     * Gets dates
     *
     * @return \DateTime[]
     */
    public function getDates(): array
    {
        return $this->container['dates'];
    }

    /**
     * Sets dates
     *
     * @param \DateTime[] $dates ISO dates. Capped at 731 — Airbnb refuses calendar writes spanning more.
     *
     * @return $this
     */
    public function setDates(array $dates): static
    {
        if (is_null($dates)) {
            throw new InvalidArgumentException('non-nullable dates cannot be null');
        }

        if ((count($dates) > 731)) {
            throw new InvalidArgumentException('invalid value for $dates when calling BatchUpdateAvailabilityRequest., number of items must be less than or equal to 731.');
        }
        $this->container['dates'] = $dates;

        return $this;
    }

    /**
     * Gets property_ids
     *
     * @return int[]
     */
    public function getPropertyIds(): array
    {
        return $this->container['property_ids'];
    }

    /**
     * Sets property_ids
     *
     * @param int[] $property_ids property_ids
     *
     * @return $this
     */
    public function setPropertyIds(array $property_ids): static
    {
        if (is_null($property_ids)) {
            throw new InvalidArgumentException('non-nullable property_ids cannot be null');
        }

        if ((count($property_ids) > 500)) {
            throw new InvalidArgumentException('invalid value for $property_ids when calling BatchUpdateAvailabilityRequest., number of items must be less than or equal to 500.');
        }
        $this->container['property_ids'] = $property_ids;

        return $this;
    }

    /**
     * Gets channels
     *
     * @return string[]|null
     */
    public function getChannels(): ?array
    {
        return $this->container['channels'];
    }

    /**
     * Sets channels
     *
     * @param string[]|null $channels Send the change to these channels only; the calendars are written either way. A `price` with `channels` is the price those channels show.
     *
     * @return $this
     */
    public function setChannels(?array $channels): static
    {
        if (is_null($channels)) {
            throw new InvalidArgumentException('non-nullable channels cannot be null');
        }
        $allowedValues = self::getChannelsAllowableValues();
        if (array_diff($channels, $allowedValues)) {
            throw new InvalidArgumentException(
                sprintf(
                    "Invalid value for 'channels', must be one of '%s'",
                    implode("', '", $allowedValues)
                )
            );
        }
        $this->container['channels'] = $channels;

        return $this;
    }

    /**
     * Gets operations
     *
     * @return \Repull\Model\ChannelScopedAvailabilityChange[]|null
     */
    public function getOperations(): ?array
    {
        return $this->container['operations'];
    }

    /**
     * Sets operations
     *
     * @param \Repull\Model\ChannelScopedAvailabilityChange[]|null $operations Several changes in one write, each with its own nights, applied to every property. Instead of `dates` + values.
     *
     * @return $this
     */
    public function setOperations(?array $operations): static
    {
        if (is_null($operations)) {
            throw new InvalidArgumentException('non-nullable operations cannot be null');
        }
        $this->container['operations'] = $operations;

        return $this;
    }

    /**
     * Gets start_date
     *
     * @return \DateTime|null
     */
    public function getStartDate(): ?\DateTime
    {
        return $this->container['start_date'];
    }

    /**
     * Sets start_date
     *
     * @param \DateTime|null $start_date With `endDate`, instead of `dates` (inclusive).
     *
     * @return $this
     */
    public function setStartDate(?\DateTime $start_date): static
    {
        if (is_null($start_date)) {
            throw new InvalidArgumentException('non-nullable start_date cannot be null');
        }
        $this->container['start_date'] = $start_date;

        return $this;
    }

    /**
     * Gets end_date
     *
     * @return \DateTime|null
     */
    public function getEndDate(): ?\DateTime
    {
        return $this->container['end_date'];
    }

    /**
     * Sets end_date
     *
     * @param \DateTime|null $end_date end_date
     *
     * @return $this
     */
    public function setEndDate(?\DateTime $end_date): static
    {
        if (is_null($end_date)) {
            throw new InvalidArgumentException('non-nullable end_date cannot be null');
        }
        $this->container['end_date'] = $end_date;

        return $this;
    }

    /**
     * Gets busy_subtype
     *
     * @return string|null
     */
    public function getBusySubtype(): ?string
    {
        return $this->container['busy_subtype'];
    }

    /**
     * Sets busy_subtype
     *
     * @param string|null $busy_subtype Airbnb: why blocked nights are blocked.
     *
     * @return $this
     */
    public function setBusySubtype(?string $busy_subtype): static
    {
        if (is_null($busy_subtype)) {
            throw new InvalidArgumentException('non-nullable busy_subtype cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['busy_subtype'] = $busy_subtype;

        return $this;
    }

    /**
     * Gets notes
     *
     * @return string|null
     */
    public function getNotes(): ?string
    {
        return $this->container['notes'];
    }

    /**
     * Sets notes
     *
     * @param string|null $notes Airbnb: the nights' note.
     *
     * @return $this
     */
    public function setNotes(?string $notes): static
    {
        if (is_null($notes)) {
            throw new InvalidArgumentException('non-nullable notes cannot be null');
        }
        $this->container['notes'] = $notes;

        return $this;
    }

    /**
     * Gets items
     *
     * @return \Repull\Model\RatePlanAvailabilityBatchWriteRequestItemsInner[]
     */
    public function getItems(): array
    {
        return $this->container['items'];
    }

    /**
     * Sets items
     *
     * @param \Repull\Model\RatePlanAvailabilityBatchWriteRequestItemsInner[] $items Booking.com rate plans only: `ratePlanId` is `booking:<id>` (or the bare Booking.com id) and `channels`, if sent, is `[\"booking\"]`. An Expedia rate plan (`expedia:<id>`) is written one listing at a time with `PUT /v1/availability/{propertyId}`.
     *
     * @return $this
     */
    public function setItems(array $items): static
    {
        if (is_null($items)) {
            throw new InvalidArgumentException('non-nullable items cannot be null');
        }

        if ((count($items) > 500)) {
            throw new InvalidArgumentException('invalid value for $items when calling BatchUpdateAvailabilityRequest., number of items must be less than or equal to 500.');
        }
        $this->container['items'] = $items;

        return $this;
    }

    /**
     * Gets verify
     *
     * @return bool|null
     */
    public function getVerify(): ?bool
    {
        return $this->container['verify'];
    }

    /**
     * Sets verify
     *
     * @param bool|null $verify Read every write back off Booking.com.
     *
     * @return $this
     */
    public function setVerify(?bool $verify): static
    {
        if (is_null($verify)) {
            throw new InvalidArgumentException('non-nullable verify cannot be null');
        }
        $this->container['verify'] = $verify;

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


