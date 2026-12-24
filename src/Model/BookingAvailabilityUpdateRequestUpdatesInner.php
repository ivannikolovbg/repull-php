<?php
/**
 * BookingAvailabilityUpdateRequestUpdatesInner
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
 * BookingAvailabilityUpdateRequestUpdatesInner Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class BookingAvailabilityUpdateRequestUpdatesInner implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'BookingAvailabilityUpdateRequest_updates_inner';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'room_id' => 'string',
        'rate_id' => 'string',
        'date_range' => '\Repull\Model\BookingAvailabilityUpdateDateRange',
        'price' => 'float',
        'currency' => 'string',
        'single_price' => 'float',
        'occupancy' => 'int',
        'rooms_to_sell' => 'int',
        'restrictions' => '\Repull\Model\BookingPricingRateUpdateRestrictions',
        'available_rooms' => 'int',
        'status' => 'string',
        'closed' => 'bool',
        'leading_occupancy' => 'int',
        'occupancies' => '\Repull\Model\BookingOccupancyRule[]'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'room_id' => null,
        'rate_id' => null,
        'date_range' => null,
        'price' => null,
        'currency' => null,
        'single_price' => null,
        'occupancy' => null,
        'rooms_to_sell' => null,
        'restrictions' => null,
        'available_rooms' => null,
        'status' => null,
        'closed' => null,
        'leading_occupancy' => null,
        'occupancies' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'room_id' => false,
        'rate_id' => false,
        'date_range' => false,
        'price' => false,
        'currency' => false,
        'single_price' => true,
        'occupancy' => true,
        'rooms_to_sell' => true,
        'restrictions' => false,
        'available_rooms' => true,
        'status' => true,
        'closed' => true,
        'leading_occupancy' => false,
        'occupancies' => false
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
        'room_id' => 'roomId',
        'rate_id' => 'rateId',
        'date_range' => 'dateRange',
        'price' => 'price',
        'currency' => 'currency',
        'single_price' => 'singlePrice',
        'occupancy' => 'occupancy',
        'rooms_to_sell' => 'roomsToSell',
        'restrictions' => 'restrictions',
        'available_rooms' => 'availableRooms',
        'status' => 'status',
        'closed' => 'closed',
        'leading_occupancy' => 'leadingOccupancy',
        'occupancies' => 'occupancies'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'room_id' => 'setRoomId',
        'rate_id' => 'setRateId',
        'date_range' => 'setDateRange',
        'price' => 'setPrice',
        'currency' => 'setCurrency',
        'single_price' => 'setSinglePrice',
        'occupancy' => 'setOccupancy',
        'rooms_to_sell' => 'setRoomsToSell',
        'restrictions' => 'setRestrictions',
        'available_rooms' => 'setAvailableRooms',
        'status' => 'setStatus',
        'closed' => 'setClosed',
        'leading_occupancy' => 'setLeadingOccupancy',
        'occupancies' => 'setOccupancies'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'room_id' => 'getRoomId',
        'rate_id' => 'getRateId',
        'date_range' => 'getDateRange',
        'price' => 'getPrice',
        'currency' => 'getCurrency',
        'single_price' => 'getSinglePrice',
        'occupancy' => 'getOccupancy',
        'rooms_to_sell' => 'getRoomsToSell',
        'restrictions' => 'getRestrictions',
        'available_rooms' => 'getAvailableRooms',
        'status' => 'getStatus',
        'closed' => 'getClosed',
        'leading_occupancy' => 'getLeadingOccupancy',
        'occupancies' => 'getOccupancies'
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

    public const STATUS_AVAILABLE = 'available';
    public const STATUS_UNAVAILABLE = 'unavailable';
    public const STATUS_ON_REQUEST = 'on_request';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getStatusAllowableValues()
    {
        return [
            self::STATUS_AVAILABLE,
            self::STATUS_UNAVAILABLE,
            self::STATUS_ON_REQUEST,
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
        $this->setIfExists('room_id', $data ?? [], null);
        $this->setIfExists('rate_id', $data ?? [], null);
        $this->setIfExists('date_range', $data ?? [], null);
        $this->setIfExists('price', $data ?? [], null);
        $this->setIfExists('currency', $data ?? [], null);
        $this->setIfExists('single_price', $data ?? [], null);
        $this->setIfExists('occupancy', $data ?? [], null);
        $this->setIfExists('rooms_to_sell', $data ?? [], null);
        $this->setIfExists('restrictions', $data ?? [], null);
        $this->setIfExists('available_rooms', $data ?? [], null);
        $this->setIfExists('status', $data ?? [], null);
        $this->setIfExists('closed', $data ?? [], null);
        $this->setIfExists('leading_occupancy', $data ?? [], null);
        $this->setIfExists('occupancies', $data ?? [], null);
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

        if ($this->container['room_id'] === null) {
            $invalidProperties[] = "'room_id' can't be null";
        }
        if ($this->container['rate_id'] === null) {
            $invalidProperties[] = "'rate_id' can't be null";
        }
        if ($this->container['date_range'] === null) {
            $invalidProperties[] = "'date_range' can't be null";
        }
        if ($this->container['price'] === null) {
            $invalidProperties[] = "'price' can't be null";
        }
        if (($this->container['price'] < 0)) {
            $invalidProperties[] = "invalid value for 'price', must be bigger than or equal to 0.";
        }

        if ($this->container['currency'] === null) {
            $invalidProperties[] = "'currency' can't be null";
        }
        if (!is_null($this->container['occupancy']) && ($this->container['occupancy'] < 1)) {
            $invalidProperties[] = "invalid value for 'occupancy', must be bigger than or equal to 1.";
        }

        $allowedValues = self::getStatusAllowableValues();
        if (!is_null($this->container['status']) && !in_array($this->container['status'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'status', must be one of '%s'",
                $this->container['status'],
                implode("', '", $allowedValues)
            );
        }

        if ($this->container['leading_occupancy'] === null) {
            $invalidProperties[] = "'leading_occupancy' can't be null";
        }
        if (($this->container['leading_occupancy'] < 1)) {
            $invalidProperties[] = "invalid value for 'leading_occupancy', must be bigger than or equal to 1.";
        }

        if ($this->container['occupancies'] === null) {
            $invalidProperties[] = "'occupancies' can't be null";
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
     * Gets room_id
     *
     * @return string
     */
    public function getRoomId(): string
    {
        return $this->container['room_id'];
    }

    /**
     * Sets room_id
     *
     * @param string $room_id Booking.com room id.
     *
     * @return $this
     */
    public function setRoomId(string $room_id): static
    {
        if (is_null($room_id)) {
            throw new InvalidArgumentException('non-nullable room_id cannot be null');
        }
        $this->container['room_id'] = $room_id;

        return $this;
    }

    /**
     * Gets rate_id
     *
     * @return string
     */
    public function getRateId(): string
    {
        return $this->container['rate_id'];
    }

    /**
     * Sets rate_id
     *
     * @param string $rate_id Booking.com rate-plan id. Its `pricingType` must be `RLO` or `OBP`.
     *
     * @return $this
     */
    public function setRateId(string $rate_id): static
    {
        if (is_null($rate_id)) {
            throw new InvalidArgumentException('non-nullable rate_id cannot be null');
        }
        $this->container['rate_id'] = $rate_id;

        return $this;
    }

    /**
     * Gets date_range
     *
     * @return \Repull\Model\BookingAvailabilityUpdateDateRange
     */
    public function getDateRange(): \Repull\Model\BookingAvailabilityUpdateDateRange
    {
        return $this->container['date_range'];
    }

    /**
     * Sets date_range
     *
     * @param \Repull\Model\BookingAvailabilityUpdateDateRange $date_range date_range
     *
     * @return $this
     */
    public function setDateRange(\Repull\Model\BookingAvailabilityUpdateDateRange $date_range): static
    {
        if (is_null($date_range)) {
            throw new InvalidArgumentException('non-nullable date_range cannot be null');
        }
        $this->container['date_range'] = $date_range;

        return $this;
    }

    /**
     * Gets price
     *
     * @return float
     */
    public function getPrice(): float
    {
        return $this->container['price'];
    }

    /**
     * Sets price
     *
     * @param float $price Nightly amount, in `currency`, for a party of `occupancy`.
     *
     * @return $this
     */
    public function setPrice(float $price): static
    {
        if (is_null($price)) {
            throw new InvalidArgumentException('non-nullable price cannot be null');
        }

        if (($price < 0)) {
            throw new InvalidArgumentException('invalid value for $price when calling BookingAvailabilityUpdateRequestUpdatesInner., must be bigger than or equal to 0.');
        }

        $this->container['price'] = $price;

        return $this;
    }

    /**
     * Gets currency
     *
     * @return string
     */
    public function getCurrency(): string
    {
        return $this->container['currency'];
    }

    /**
     * Sets currency
     *
     * @param string $currency Currency the rate plan is sold in.
     *
     * @return $this
     */
    public function setCurrency(string $currency): static
    {
        if (is_null($currency)) {
            throw new InvalidArgumentException('non-nullable currency cannot be null');
        }
        $this->container['currency'] = $currency;

        return $this;
    }

    /**
     * Gets single_price
     *
     * @return float|null
     */
    public function getSinglePrice(): ?float
    {
        return $this->container['single_price'];
    }

    /**
     * Sets single_price
     *
     * @param float|null $single_price Optional single-occupancy amount, written alongside the main amount.
     *
     * @return $this
     */
    public function setSinglePrice(?float $single_price): static
    {
        if (is_null($single_price)) {
            array_push($this->openAPINullablesSetToNull, 'single_price');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('single_price', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['single_price'] = $single_price;

        return $this;
    }

    /**
     * Gets occupancy
     *
     * @return int|null
     */
    public function getOccupancy(): ?int
    {
        return $this->container['occupancy'];
    }

    /**
     * Sets occupancy
     *
     * @param int|null $occupancy The party size this rate plan prices — a key, not a preference. Booking.com stores the amount against this number: above the rate plan's own maximum it declines the price in silence and the night keeps its old value; below it, it answers 400 and the old price stays published. Omit it and Repull resolves it from Booking.com's own data for this (room, rate plan) and echoes the value and its source back in `occupancy[]`. When it cannot be resolved the write is refused with `422` naming `updates[N].occupancy` — a price is never sent at a guessed party size.
     *
     * @return $this
     */
    public function setOccupancy(?int $occupancy): static
    {
        if (is_null($occupancy)) {
            array_push($this->openAPINullablesSetToNull, 'occupancy');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('occupancy', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }

        if (!is_null($occupancy) && ($occupancy < 1)) {
            throw new InvalidArgumentException('invalid value for $occupancy when calling BookingAvailabilityUpdateRequestUpdatesInner., must be bigger than or equal to 1.');
        }

        $this->container['occupancy'] = $occupancy;

        return $this;
    }

    /**
     * Gets rooms_to_sell
     *
     * @return int|null
     * @deprecated
     */
    public function getRoomsToSell(): ?int
    {
        return $this->container['rooms_to_sell'];
    }

    /**
     * Sets rooms_to_sell
     *
     * @param int|null $rooms_to_sell Refused. A rate update carries prices only; sending this returns `422 inventory_not_in_rate_update` naming `updates[N].roomsToSell`. Write inventory with `type: \"availability\"` and `availableRooms` (plus `closed: true` for a stop-sell).
     *
     * @return $this
     * @deprecated
     */
    public function setRoomsToSell(?int $rooms_to_sell): static
    {
        if (is_null($rooms_to_sell)) {
            array_push($this->openAPINullablesSetToNull, 'rooms_to_sell');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('rooms_to_sell', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['rooms_to_sell'] = $rooms_to_sell;

        return $this;
    }

    /**
     * Gets restrictions
     *
     * @return \Repull\Model\BookingPricingRateUpdateRestrictions|null
     */
    public function getRestrictions(): ?\Repull\Model\BookingPricingRateUpdateRestrictions
    {
        return $this->container['restrictions'];
    }

    /**
     * Sets restrictions
     *
     * @param \Repull\Model\BookingPricingRateUpdateRestrictions|null $restrictions restrictions
     *
     * @return $this
     */
    public function setRestrictions(?\Repull\Model\BookingPricingRateUpdateRestrictions $restrictions): static
    {
        if (is_null($restrictions)) {
            throw new InvalidArgumentException('non-nullable restrictions cannot be null');
        }
        $this->container['restrictions'] = $restrictions;

        return $this;
    }

    /**
     * Gets available_rooms
     *
     * @return int|null
     */
    public function getAvailableRooms(): ?int
    {
        return $this->container['available_rooms'];
    }

    /**
     * Sets available_rooms
     *
     * @param int|null $available_rooms Rooms to sell (`roomstosell`). `0` blocks the room for the range. Omit it to leave inventory alone — `0` is a stop-sell, not a no-op.
     *
     * @return $this
     */
    public function setAvailableRooms(?int $available_rooms): static
    {
        if (is_null($available_rooms)) {
            array_push($this->openAPINullablesSetToNull, 'available_rooms');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('available_rooms', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['available_rooms'] = $available_rooms;

        return $this;
    }

    /**
     * Gets status
     *
     * @return string|null
     */
    public function getStatus(): ?string
    {
        return $this->container['status'];
    }

    /**
     * Sets status
     *
     * @param string|null $status status
     *
     * @return $this
     */
    public function setStatus(?string $status): static
    {
        if (is_null($status)) {
            array_push($this->openAPINullablesSetToNull, 'status');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('status', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['status'] = $status;

        return $this;
    }

    /**
     * Gets closed
     *
     * @return bool|null
     */
    public function getClosed(): ?bool
    {
        return $this->container['closed'];
    }

    /**
     * Sets closed
     *
     * @param bool|null $closed Dedicated stop-sell flag (`<closed>` in Booking's XML). `true` fully stops sale for the room/date-range regardless of `availableRooms`.
     *
     * @return $this
     */
    public function setClosed(?bool $closed): static
    {
        if (is_null($closed)) {
            array_push($this->openAPINullablesSetToNull, 'closed');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('closed', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['closed'] = $closed;

        return $this;
    }

    /**
     * Gets leading_occupancy
     *
     * @return int
     */
    public function getLeadingOccupancy(): int
    {
        return $this->container['leading_occupancy'];
    }

    /**
     * Sets leading_occupancy
     *
     * @param int $leading_occupancy The party size the nightly price is for. Must equal the rate plan's `maxPersons` (`GET /v1/channels/booking/properties/{id}/rooms`): Booking.com accepts a different value and then drops every nightly price on the rate plan, so any other value is refused with `422`.
     *
     * @return $this
     */
    public function setLeadingOccupancy(int $leading_occupancy): static
    {
        if (is_null($leading_occupancy)) {
            throw new InvalidArgumentException('non-nullable leading_occupancy cannot be null');
        }

        if (($leading_occupancy < 1)) {
            throw new InvalidArgumentException('invalid value for $leading_occupancy when calling BookingAvailabilityUpdateRequestUpdatesInner., must be bigger than or equal to 1.');
        }

        $this->container['leading_occupancy'] = $leading_occupancy;

        return $this;
    }

    /**
     * Gets occupancies
     *
     * @return \Repull\Model\BookingOccupancyRule[]
     */
    public function getOccupancies(): array
    {
        return $this->container['occupancies'];
    }

    /**
     * Sets occupancies
     *
     * @param \Repull\Model\BookingOccupancyRule[] $occupancies The rules, one per party size. `rules` is accepted as an alias. Empty removes every rule.
     *
     * @return $this
     */
    public function setOccupancies(array $occupancies): static
    {
        if (is_null($occupancies)) {
            throw new InvalidArgumentException('non-nullable occupancies cannot be null');
        }
        $this->container['occupancies'] = $occupancies;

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


