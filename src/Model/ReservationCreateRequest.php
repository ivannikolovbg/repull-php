<?php
/**
 * ReservationCreateRequest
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
 * ReservationCreateRequest Class Doc Comment
 *
 * @description Which fields a listing takes depends on whether it is managed in a PMS — see the operation description and &#x60;GET /v1/listings/{id}&#x60; → &#x60;capabilities.reservations&#x60;. A field the listing cannot take is refused by name (&#x60;422 unsupported_field&#x60;), never dropped. Send &#x60;listingId&#x60; for one unit, or &#x60;units&#x60; for several units in one booking.
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class ReservationCreateRequest implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'ReservationCreateRequest';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'listing_id' => 'int',
        'units' => '\Repull\Model\ReservationUnitLine[]',
        'group_hold_id' => 'string',
        'check_in' => '\DateTime',
        'check_out' => '\DateTime',
        'guest' => '\Repull\Model\ReservationGuestInput',
        'platform' => 'string',
        'status' => 'string',
        'adults' => 'int',
        'children' => 'int',
        'guest_count' => 'int',
        'total_price' => 'float',
        'notes' => 'string',
        'unit_id' => 'string',
        'send_confirmation_email' => 'bool',
        'check_in_time' => 'string',
        'check_out_time' => 'string',
        'guest_id' => 'int',
        'currency' => 'string'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'listing_id' => null,
        'units' => null,
        'group_hold_id' => null,
        'check_in' => 'date',
        'check_out' => 'date',
        'guest' => null,
        'platform' => null,
        'status' => null,
        'adults' => null,
        'children' => null,
        'guest_count' => null,
        'total_price' => null,
        'notes' => null,
        'unit_id' => null,
        'send_confirmation_email' => null,
        'check_in_time' => null,
        'check_out_time' => null,
        'guest_id' => null,
        'currency' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'listing_id' => false,
        'units' => false,
        'group_hold_id' => false,
        'check_in' => false,
        'check_out' => false,
        'guest' => false,
        'platform' => false,
        'status' => false,
        'adults' => false,
        'children' => false,
        'guest_count' => false,
        'total_price' => false,
        'notes' => false,
        'unit_id' => false,
        'send_confirmation_email' => false,
        'check_in_time' => false,
        'check_out_time' => false,
        'guest_id' => false,
        'currency' => false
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
        'listing_id' => 'listingId',
        'units' => 'units',
        'group_hold_id' => 'groupHoldId',
        'check_in' => 'checkIn',
        'check_out' => 'checkOut',
        'guest' => 'guest',
        'platform' => 'platform',
        'status' => 'status',
        'adults' => 'adults',
        'children' => 'children',
        'guest_count' => 'guestCount',
        'total_price' => 'totalPrice',
        'notes' => 'notes',
        'unit_id' => 'unitId',
        'send_confirmation_email' => 'sendConfirmationEmail',
        'check_in_time' => 'checkInTime',
        'check_out_time' => 'checkOutTime',
        'guest_id' => 'guestId',
        'currency' => 'currency'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'listing_id' => 'setListingId',
        'units' => 'setUnits',
        'group_hold_id' => 'setGroupHoldId',
        'check_in' => 'setCheckIn',
        'check_out' => 'setCheckOut',
        'guest' => 'setGuest',
        'platform' => 'setPlatform',
        'status' => 'setStatus',
        'adults' => 'setAdults',
        'children' => 'setChildren',
        'guest_count' => 'setGuestCount',
        'total_price' => 'setTotalPrice',
        'notes' => 'setNotes',
        'unit_id' => 'setUnitId',
        'send_confirmation_email' => 'setSendConfirmationEmail',
        'check_in_time' => 'setCheckInTime',
        'check_out_time' => 'setCheckOutTime',
        'guest_id' => 'setGuestId',
        'currency' => 'setCurrency'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'listing_id' => 'getListingId',
        'units' => 'getUnits',
        'group_hold_id' => 'getGroupHoldId',
        'check_in' => 'getCheckIn',
        'check_out' => 'getCheckOut',
        'guest' => 'getGuest',
        'platform' => 'getPlatform',
        'status' => 'getStatus',
        'adults' => 'getAdults',
        'children' => 'getChildren',
        'guest_count' => 'getGuestCount',
        'total_price' => 'getTotalPrice',
        'notes' => 'getNotes',
        'unit_id' => 'getUnitId',
        'send_confirmation_email' => 'getSendConfirmationEmail',
        'check_in_time' => 'getCheckInTime',
        'check_out_time' => 'getCheckOutTime',
        'guest_id' => 'getGuestId',
        'currency' => 'getCurrency'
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

    public const PLATFORM_DIRECT = 'direct';
    public const PLATFORM_WEBSITE = 'website';
    public const PLATFORM_OWNER = 'owner';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_TENTATIVE = 'tentative';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getPlatformAllowableValues()
    {
        return [
            self::PLATFORM_DIRECT,
            self::PLATFORM_WEBSITE,
            self::PLATFORM_OWNER,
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
            self::STATUS_CONFIRMED,
            self::STATUS_TENTATIVE,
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
        $this->setIfExists('listing_id', $data ?? [], null);
        $this->setIfExists('units', $data ?? [], null);
        $this->setIfExists('group_hold_id', $data ?? [], null);
        $this->setIfExists('check_in', $data ?? [], null);
        $this->setIfExists('check_out', $data ?? [], null);
        $this->setIfExists('guest', $data ?? [], null);
        $this->setIfExists('platform', $data ?? [], 'direct');
        $this->setIfExists('status', $data ?? [], 'confirmed');
        $this->setIfExists('adults', $data ?? [], null);
        $this->setIfExists('children', $data ?? [], null);
        $this->setIfExists('guest_count', $data ?? [], null);
        $this->setIfExists('total_price', $data ?? [], null);
        $this->setIfExists('notes', $data ?? [], null);
        $this->setIfExists('unit_id', $data ?? [], null);
        $this->setIfExists('send_confirmation_email', $data ?? [], null);
        $this->setIfExists('check_in_time', $data ?? [], null);
        $this->setIfExists('check_out_time', $data ?? [], null);
        $this->setIfExists('guest_id', $data ?? [], null);
        $this->setIfExists('currency', $data ?? [], null);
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

        if (!is_null($this->container['units']) && (count($this->container['units']) > 50)) {
            $invalidProperties[] = "invalid value for 'units', number of items must be less than or equal to 50.";
        }

        if (!is_null($this->container['units']) && (count($this->container['units']) < 1)) {
            $invalidProperties[] = "invalid value for 'units', number of items must be greater than or equal to 1.";
        }

        if ($this->container['check_in'] === null) {
            $invalidProperties[] = "'check_in' can't be null";
        }
        if ($this->container['check_out'] === null) {
            $invalidProperties[] = "'check_out' can't be null";
        }
        if ($this->container['guest'] === null) {
            $invalidProperties[] = "'guest' can't be null";
        }
        $allowedValues = self::getPlatformAllowableValues();
        if (!is_null($this->container['platform']) && !in_array($this->container['platform'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'platform', must be one of '%s'",
                $this->container['platform'],
                implode("', '", $allowedValues)
            );
        }

        $allowedValues = self::getStatusAllowableValues();
        if (!is_null($this->container['status']) && !in_array($this->container['status'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'status', must be one of '%s'",
                $this->container['status'],
                implode("', '", $allowedValues)
            );
        }

        if (!is_null($this->container['adults']) && ($this->container['adults'] < 1)) {
            $invalidProperties[] = "invalid value for 'adults', must be bigger than or equal to 1.";
        }

        if (!is_null($this->container['children']) && ($this->container['children'] < 0)) {
            $invalidProperties[] = "invalid value for 'children', must be bigger than or equal to 0.";
        }

        if (!is_null($this->container['guest_count']) && ($this->container['guest_count'] < 1)) {
            $invalidProperties[] = "invalid value for 'guest_count', must be bigger than or equal to 1.";
        }

        if (!is_null($this->container['total_price']) && ($this->container['total_price'] < 0)) {
            $invalidProperties[] = "invalid value for 'total_price', must be bigger than or equal to 0.";
        }

        if (!is_null($this->container['notes']) && (mb_strlen($this->container['notes']) > 5000)) {
            $invalidProperties[] = "invalid value for 'notes', the character length must be smaller than or equal to 5000.";
        }

        if (!is_null($this->container['check_in_time']) && !preg_match("/^([01]\\d|2[0-3]):[0-5]\\d$/", $this->container['check_in_time'])) {
            $invalidProperties[] = "invalid value for 'check_in_time', must be conform to the pattern /^([01]\\d|2[0-3]):[0-5]\\d$/.";
        }

        if (!is_null($this->container['check_out_time']) && !preg_match("/^([01]\\d|2[0-3]):[0-5]\\d$/", $this->container['check_out_time'])) {
            $invalidProperties[] = "invalid value for 'check_out_time', must be conform to the pattern /^([01]\\d|2[0-3]):[0-5]\\d$/.";
        }

        if (!is_null($this->container['currency']) && (mb_strlen($this->container['currency']) > 3)) {
            $invalidProperties[] = "invalid value for 'currency', the character length must be smaller than or equal to 3.";
        }

        if (!is_null($this->container['currency']) && (mb_strlen($this->container['currency']) < 3)) {
            $invalidProperties[] = "invalid value for 'currency', the character length must be bigger than or equal to 3.";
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
     * Gets listing_id
     *
     * @return int|null
     */
    public function getListingId(): ?int
    {
        return $this->container['listing_id'];
    }

    /**
     * Sets listing_id
     *
     * @param int|null $listing_id Internal Repull property id — see `GET /v1/properties`. Required unless `units` is sent (then optional, and one of its lines).
     *
     * @return $this
     */
    public function setListingId(?int $listing_id): static
    {
        if (is_null($listing_id)) {
            throw new InvalidArgumentException('non-nullable listing_id cannot be null');
        }
        $this->container['listing_id'] = $listing_id;

        return $this;
    }

    /**
     * Gets units
     *
     * @return \Repull\Model\ReservationUnitLine[]|null
     */
    public function getUnits(): ?array
    {
        return $this->container['units'];
    }

    /**
     * Sets units
     *
     * @param \Repull\Model\ReservationUnitLine[]|null $units Several units (rooms) in ONE booking, all in one property — where `capabilities.reservations.multiUnit` is true. Each line is a listing (room type), how many units of it, and the guests in EACH of those units; a line with `unitId` books that one unit. Every unit becomes its own reservation (`reservations` in the response). Changing or cancelling one unit of such a booking is done in the PMS (`409 pms_group_booking`).
     *
     * @return $this
     */
    public function setUnits(?array $units): static
    {
        if (is_null($units)) {
            throw new InvalidArgumentException('non-nullable units cannot be null');
        }

        if ((count($units) > 50)) {
            throw new InvalidArgumentException('invalid value for $units when calling ReservationCreateRequest., number of items must be less than or equal to 50.');
        }
        if ((count($units) < 1)) {
            throw new InvalidArgumentException('invalid length for $units when calling ReservationCreateRequest., number of items must be greater than or equal to 1.');
        }
        $this->container['units'] = $units;

        return $this;
    }

    /**
     * Gets group_hold_id
     *
     * @return string|null
     */
    public function getGroupHoldId(): ?string
    {
        return $this->container['group_hold_id'];
    }

    /**
     * Sets group_hold_id
     *
     * @param string|null $group_hold_id Book against a group hold (`GET /v1/group-holds` → `id`), where `capabilities.reservations.groupHoldBooking` is true.
     *
     * @return $this
     */
    public function setGroupHoldId(?string $group_hold_id): static
    {
        if (is_null($group_hold_id)) {
            throw new InvalidArgumentException('non-nullable group_hold_id cannot be null');
        }
        $this->container['group_hold_id'] = $group_hold_id;

        return $this;
    }

    /**
     * Gets check_in
     *
     * @return \DateTime
     */
    public function getCheckIn(): \DateTime
    {
        return $this->container['check_in'];
    }

    /**
     * Sets check_in
     *
     * @param \DateTime $check_in check_in
     *
     * @return $this
     */
    public function setCheckIn(\DateTime $check_in): static
    {
        if (is_null($check_in)) {
            throw new InvalidArgumentException('non-nullable check_in cannot be null');
        }
        $this->container['check_in'] = $check_in;

        return $this;
    }

    /**
     * Gets check_out
     *
     * @return \DateTime
     */
    public function getCheckOut(): \DateTime
    {
        return $this->container['check_out'];
    }

    /**
     * Sets check_out
     *
     * @param \DateTime $check_out Must be after `checkIn`.
     *
     * @return $this
     */
    public function setCheckOut(\DateTime $check_out): static
    {
        if (is_null($check_out)) {
            throw new InvalidArgumentException('non-nullable check_out cannot be null');
        }
        $this->container['check_out'] = $check_out;

        return $this;
    }

    /**
     * Gets guest
     *
     * @return \Repull\Model\ReservationGuestInput
     */
    public function getGuest(): \Repull\Model\ReservationGuestInput
    {
        return $this->container['guest'];
    }

    /**
     * Sets guest
     *
     * @param \Repull\Model\ReservationGuestInput $guest guest
     *
     * @return $this
     */
    public function setGuest(\Repull\Model\ReservationGuestInput $guest): static
    {
        if (is_null($guest)) {
            throw new InvalidArgumentException('non-nullable guest cannot be null');
        }
        $this->container['guest'] = $guest;

        return $this;
    }

    /**
     * Gets platform
     *
     * @return string|null
     */
    public function getPlatform(): ?string
    {
        return $this->container['platform'];
    }

    /**
     * Sets platform
     *
     * @param string|null $platform OTA platforms are deliberately absent — those reservations are owned by the channel and arrive through sync. `owner` is refused on a PMS listing (block owner stays in the PMS).
     *
     * @return $this
     */
    public function setPlatform(?string $platform): static
    {
        if (is_null($platform)) {
            throw new InvalidArgumentException('non-nullable platform cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['platform'] = $platform;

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
     * @param string|null $status `confirmed` (default) or `tentative` (an optional hold, where the PMS has one). On a listing not managed in a PMS the value is passed to the reservation pipeline as before.
     *
     * @return $this
     */
    public function setStatus(?string $status): static
    {
        if (is_null($status)) {
            throw new InvalidArgumentException('non-nullable status cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['status'] = $status;

        return $this;
    }

    /**
     * Gets adults
     *
     * @return int|null
     */
    public function getAdults(): ?int
    {
        return $this->container['adults'];
    }

    /**
     * Sets adults
     *
     * @param int|null $adults adults
     *
     * @return $this
     */
    public function setAdults(?int $adults): static
    {
        if (is_null($adults)) {
            throw new InvalidArgumentException('non-nullable adults cannot be null');
        }

        if (($adults < 1)) {
            throw new InvalidArgumentException('invalid value for $adults when calling ReservationCreateRequest., must be bigger than or equal to 1.');
        }

        $this->container['adults'] = $adults;

        return $this;
    }

    /**
     * Gets children
     *
     * @return int|null
     */
    public function getChildren(): ?int
    {
        return $this->container['children'];
    }

    /**
     * Sets children
     *
     * @param int|null $children children
     *
     * @return $this
     */
    public function setChildren(?int $children): static
    {
        if (is_null($children)) {
            throw new InvalidArgumentException('non-nullable children cannot be null');
        }

        if (($children < 0)) {
            throw new InvalidArgumentException('invalid value for $children when calling ReservationCreateRequest., must be bigger than or equal to 0.');
        }

        $this->container['children'] = $children;

        return $this;
    }

    /**
     * Gets guest_count
     *
     * @return int|null
     */
    public function getGuestCount(): ?int
    {
        return $this->container['guest_count'];
    }

    /**
     * Sets guest_count
     *
     * @param int|null $guest_count Total guests. On a PMS listing without `adults`, used as the adult count.
     *
     * @return $this
     */
    public function setGuestCount(?int $guest_count): static
    {
        if (is_null($guest_count)) {
            throw new InvalidArgumentException('non-nullable guest_count cannot be null');
        }

        if (($guest_count < 1)) {
            throw new InvalidArgumentException('invalid value for $guest_count when calling ReservationCreateRequest., must be bigger than or equal to 1.');
        }

        $this->container['guest_count'] = $guest_count;

        return $this;
    }

    /**
     * Gets total_price
     *
     * @return float|null
     */
    public function getTotalPrice(): ?float
    {
        return $this->container['total_price'];
    }

    /**
     * Sets total_price
     *
     * @param float|null $total_price PMS listings only: the total for the whole stay, in the listing's currency. Honoured where `capabilities.reservations.customPrice` is true; omit it and the PMS prices the stay (from its quote where it has one). Refused on a listing not managed in a PMS, whose rate engine prices the stay.
     *
     * @return $this
     */
    public function setTotalPrice(?float $total_price): static
    {
        if (is_null($total_price)) {
            throw new InvalidArgumentException('non-nullable total_price cannot be null');
        }

        if (($total_price < 0)) {
            throw new InvalidArgumentException('invalid value for $total_price when calling ReservationCreateRequest., must be bigger than or equal to 0.');
        }

        $this->container['total_price'] = $total_price;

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
     * @param string|null $notes PMS listings only: booking notes stored in the PMS.
     *
     * @return $this
     */
    public function setNotes(?string $notes): static
    {
        if (is_null($notes)) {
            throw new InvalidArgumentException('non-nullable notes cannot be null');
        }
        if ((mb_strlen($notes) > 5000)) {
            throw new InvalidArgumentException('invalid length for $notes when calling ReservationCreateRequest., must be smaller than or equal to 5000.');
        }

        $this->container['notes'] = $notes;

        return $this;
    }

    /**
     * Gets unit_id
     *
     * @return string|null
     */
    public function getUnitId(): ?string
    {
        return $this->container['unit_id'];
    }

    /**
     * Sets unit_id
     *
     * @param string|null $unit_id PMS listings only: book this unit (`GET /v1/listings/{id}` → `units[].id`). Refused by PMSs that cannot target a unit.
     *
     * @return $this
     */
    public function setUnitId(?string $unit_id): static
    {
        if (is_null($unit_id)) {
            throw new InvalidArgumentException('non-nullable unit_id cannot be null');
        }
        $this->container['unit_id'] = $unit_id;

        return $this;
    }

    /**
     * Gets send_confirmation_email
     *
     * @return bool|null
     */
    public function getSendConfirmationEmail(): ?bool
    {
        return $this->container['send_confirmation_email'];
    }

    /**
     * Sets send_confirmation_email
     *
     * @param bool|null $send_confirmation_email PMS listings only: ask the PMS to email the guest its own confirmation, where the PMS supports it.
     *
     * @return $this
     */
    public function setSendConfirmationEmail(?bool $send_confirmation_email): static
    {
        if (is_null($send_confirmation_email)) {
            throw new InvalidArgumentException('non-nullable send_confirmation_email cannot be null');
        }
        $this->container['send_confirmation_email'] = $send_confirmation_email;

        return $this;
    }

    /**
     * Gets check_in_time
     *
     * @return string|null
     */
    public function getCheckInTime(): ?string
    {
        return $this->container['check_in_time'];
    }

    /**
     * Sets check_in_time
     *
     * @param string|null $check_in_time Listings not managed in a PMS only.
     *
     * @return $this
     */
    public function setCheckInTime(?string $check_in_time): static
    {
        if (is_null($check_in_time)) {
            throw new InvalidArgumentException('non-nullable check_in_time cannot be null');
        }

        if ((!preg_match("/^([01]\\d|2[0-3]):[0-5]\\d$/", ObjectSerializer::toString($check_in_time)))) {
            throw new InvalidArgumentException("invalid value for \$check_in_time when calling ReservationCreateRequest., must conform to the pattern /^([01]\\d|2[0-3]):[0-5]\\d$/.");
        }

        $this->container['check_in_time'] = $check_in_time;

        return $this;
    }

    /**
     * Gets check_out_time
     *
     * @return string|null
     */
    public function getCheckOutTime(): ?string
    {
        return $this->container['check_out_time'];
    }

    /**
     * Sets check_out_time
     *
     * @param string|null $check_out_time Listings not managed in a PMS only.
     *
     * @return $this
     */
    public function setCheckOutTime(?string $check_out_time): static
    {
        if (is_null($check_out_time)) {
            throw new InvalidArgumentException('non-nullable check_out_time cannot be null');
        }

        if ((!preg_match("/^([01]\\d|2[0-3]):[0-5]\\d$/", ObjectSerializer::toString($check_out_time)))) {
            throw new InvalidArgumentException("invalid value for \$check_out_time when calling ReservationCreateRequest., must conform to the pattern /^([01]\\d|2[0-3]):[0-5]\\d$/.");
        }

        $this->container['check_out_time'] = $check_out_time;

        return $this;
    }

    /**
     * Gets guest_id
     *
     * @return int|null
     */
    public function getGuestId(): ?int
    {
        return $this->container['guest_id'];
    }

    /**
     * Sets guest_id
     *
     * @param int|null $guest_id Listings not managed in a PMS only: attach an existing guest instead of matching/creating one. Must belong to this workspace.
     *
     * @return $this
     */
    public function setGuestId(?int $guest_id): static
    {
        if (is_null($guest_id)) {
            throw new InvalidArgumentException('non-nullable guest_id cannot be null');
        }
        $this->container['guest_id'] = $guest_id;

        return $this;
    }

    /**
     * Gets currency
     *
     * @return string|null
     */
    public function getCurrency(): ?string
    {
        return $this->container['currency'];
    }

    /**
     * Sets currency
     *
     * @param string|null $currency Listings not managed in a PMS only (a PMS books in the property's currency).
     *
     * @return $this
     */
    public function setCurrency(?string $currency): static
    {
        if (is_null($currency)) {
            throw new InvalidArgumentException('non-nullable currency cannot be null');
        }
        if ((mb_strlen($currency) > 3)) {
            throw new InvalidArgumentException('invalid length for $currency when calling ReservationCreateRequest., must be smaller than or equal to 3.');
        }
        if ((mb_strlen($currency) < 3)) {
            throw new InvalidArgumentException('invalid length for $currency when calling ReservationCreateRequest., must be bigger than or equal to 3.');
        }

        $this->container['currency'] = $currency;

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


