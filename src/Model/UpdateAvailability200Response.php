<?php
/**
 * UpdateAvailability200Response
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
 * UpdateAvailability200Response Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class UpdateAvailability200Response implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'updateAvailability_200_response';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'listing_ids' => 'string[]',
        'dates' => 'int',
        'operations' => 'int',
        'synced' => '\Repull\Model\AvailabilityWriteResultSynced',
        'kept_closed' => '\Repull\Model\KeptClosedNight[]',
        'warning' => 'string',
        'property_id' => 'string',
        'channel' => 'string',
        'hotel_id' => 'string',
        'room_id' => 'string',
        'rate_plan_id' => 'string',
        'pricing_model' => 'string',
        'ranges' => '\Repull\Model\RatePlanAvailabilityWriteResultRangesInner[]',
        'mismatches' => '\Repull\Model\RatePlanAvailabilityWriteResultMismatchesInner[]',
        'applied' => 'string',
        'rates' => 'array<string,mixed>',
        'availability' => 'array<string,mixed>',
        'success' => 'bool',
        'pricing_model_set' => 'string'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'listing_ids' => null,
        'dates' => null,
        'operations' => null,
        'synced' => null,
        'kept_closed' => null,
        'warning' => null,
        'property_id' => null,
        'channel' => null,
        'hotel_id' => null,
        'room_id' => null,
        'rate_plan_id' => null,
        'pricing_model' => null,
        'ranges' => null,
        'mismatches' => null,
        'applied' => null,
        'rates' => null,
        'availability' => null,
        'success' => null,
        'pricing_model_set' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'listing_ids' => false,
        'dates' => false,
        'operations' => false,
        'synced' => false,
        'kept_closed' => false,
        'warning' => false,
        'property_id' => false,
        'channel' => false,
        'hotel_id' => false,
        'room_id' => false,
        'rate_plan_id' => false,
        'pricing_model' => true,
        'ranges' => false,
        'mismatches' => false,
        'applied' => false,
        'rates' => false,
        'availability' => false,
        'success' => false,
        'pricing_model_set' => false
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
        'listing_ids' => 'listingIds',
        'dates' => 'dates',
        'operations' => 'operations',
        'synced' => 'synced',
        'kept_closed' => 'keptClosed',
        'warning' => 'warning',
        'property_id' => 'propertyId',
        'channel' => 'channel',
        'hotel_id' => 'hotelId',
        'room_id' => 'roomId',
        'rate_plan_id' => 'ratePlanId',
        'pricing_model' => 'pricingModel',
        'ranges' => 'ranges',
        'mismatches' => 'mismatches',
        'applied' => 'applied',
        'rates' => 'rates',
        'availability' => 'availability',
        'success' => 'success',
        'pricing_model_set' => 'pricingModelSet'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'listing_ids' => 'setListingIds',
        'dates' => 'setDates',
        'operations' => 'setOperations',
        'synced' => 'setSynced',
        'kept_closed' => 'setKeptClosed',
        'warning' => 'setWarning',
        'property_id' => 'setPropertyId',
        'channel' => 'setChannel',
        'hotel_id' => 'setHotelId',
        'room_id' => 'setRoomId',
        'rate_plan_id' => 'setRatePlanId',
        'pricing_model' => 'setPricingModel',
        'ranges' => 'setRanges',
        'mismatches' => 'setMismatches',
        'applied' => 'setApplied',
        'rates' => 'setRates',
        'availability' => 'setAvailability',
        'success' => 'setSuccess',
        'pricing_model_set' => 'setPricingModelSet'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'listing_ids' => 'getListingIds',
        'dates' => 'getDates',
        'operations' => 'getOperations',
        'synced' => 'getSynced',
        'kept_closed' => 'getKeptClosed',
        'warning' => 'getWarning',
        'property_id' => 'getPropertyId',
        'channel' => 'getChannel',
        'hotel_id' => 'getHotelId',
        'room_id' => 'getRoomId',
        'rate_plan_id' => 'getRatePlanId',
        'pricing_model' => 'getPricingModel',
        'ranges' => 'getRanges',
        'mismatches' => 'getMismatches',
        'applied' => 'getApplied',
        'rates' => 'getRates',
        'availability' => 'getAvailability',
        'success' => 'getSuccess',
        'pricing_model_set' => 'getPricingModelSet'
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

    public const CHANNEL_BOOKING = 'booking';
    public const CHANNEL_EXPEDIA = 'expedia';
    public const PRICING_MODEL_PER_DAY = 'per_day';
    public const PRICING_MODEL_OCCUPANCY_BASED = 'occupancy_based';
    public const APPLIED_VERIFIED = 'verified';
    public const APPLIED_ACKNOWLEDGED = 'acknowledged';
    public const APPLIED_UNVERIFIED = 'unverified';
    public const APPLIED_MISMATCH = 'mismatch';
    public const APPLIED_PARTIAL = 'partial';
    public const APPLIED_REJECTED = 'rejected';
    public const PRICING_MODEL_SET_STANDARD = 'STANDARD';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getChannelAllowableValues()
    {
        return [
            self::CHANNEL_BOOKING,
            self::CHANNEL_EXPEDIA,
        ];
    }

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getPricingModelAllowableValues()
    {
        return [
            self::PRICING_MODEL_PER_DAY,
            self::PRICING_MODEL_OCCUPANCY_BASED,
        ];
    }

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getAppliedAllowableValues()
    {
        return [
            self::APPLIED_VERIFIED,
            self::APPLIED_ACKNOWLEDGED,
            self::APPLIED_UNVERIFIED,
            self::APPLIED_MISMATCH,
            self::APPLIED_PARTIAL,
            self::APPLIED_REJECTED,
        ];
    }

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getPricingModelSetAllowableValues()
    {
        return [
            self::PRICING_MODEL_SET_STANDARD,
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
        $this->setIfExists('listing_ids', $data ?? [], null);
        $this->setIfExists('dates', $data ?? [], null);
        $this->setIfExists('operations', $data ?? [], null);
        $this->setIfExists('synced', $data ?? [], null);
        $this->setIfExists('kept_closed', $data ?? [], null);
        $this->setIfExists('warning', $data ?? [], null);
        $this->setIfExists('property_id', $data ?? [], null);
        $this->setIfExists('channel', $data ?? [], null);
        $this->setIfExists('hotel_id', $data ?? [], null);
        $this->setIfExists('room_id', $data ?? [], null);
        $this->setIfExists('rate_plan_id', $data ?? [], null);
        $this->setIfExists('pricing_model', $data ?? [], null);
        $this->setIfExists('ranges', $data ?? [], null);
        $this->setIfExists('mismatches', $data ?? [], null);
        $this->setIfExists('applied', $data ?? [], null);
        $this->setIfExists('rates', $data ?? [], null);
        $this->setIfExists('availability', $data ?? [], null);
        $this->setIfExists('success', $data ?? [], null);
        $this->setIfExists('pricing_model_set', $data ?? [], null);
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

        $allowedValues = self::getChannelAllowableValues();
        if (!is_null($this->container['channel']) && !in_array($this->container['channel'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'channel', must be one of '%s'",
                $this->container['channel'],
                implode("', '", $allowedValues)
            );
        }

        $allowedValues = self::getPricingModelAllowableValues();
        if (!is_null($this->container['pricing_model']) && !in_array($this->container['pricing_model'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'pricing_model', must be one of '%s'",
                $this->container['pricing_model'],
                implode("', '", $allowedValues)
            );
        }

        $allowedValues = self::getAppliedAllowableValues();
        if (!is_null($this->container['applied']) && !in_array($this->container['applied'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'applied', must be one of '%s'",
                $this->container['applied'],
                implode("', '", $allowedValues)
            );
        }

        $allowedValues = self::getPricingModelSetAllowableValues();
        if (!is_null($this->container['pricing_model_set']) && !in_array($this->container['pricing_model_set'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'pricing_model_set', must be one of '%s'",
                $this->container['pricing_model_set'],
                implode("', '", $allowedValues)
            );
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
     * @param string[]|null $listing_ids listing_ids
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
     * Gets dates
     *
     * @return int|null
     */
    public function getDates(): ?int
    {
        return $this->container['dates'];
    }

    /**
     * Sets dates
     *
     * @param int|null $dates dates
     *
     * @return $this
     */
    public function setDates(?int $dates): static
    {
        if (is_null($dates)) {
            throw new InvalidArgumentException('non-nullable dates cannot be null');
        }
        $this->container['dates'] = $dates;

        return $this;
    }

    /**
     * Gets operations
     *
     * @return int|null
     */
    public function getOperations(): ?int
    {
        return $this->container['operations'];
    }

    /**
     * Sets operations
     *
     * @param int|null $operations How many operations were applied: the length of `operations[]`, or 1 for a write with one value set.
     *
     * @return $this
     */
    public function setOperations(?int $operations): static
    {
        if (is_null($operations)) {
            throw new InvalidArgumentException('non-nullable operations cannot be null');
        }
        $this->container['operations'] = $operations;

        return $this;
    }

    /**
     * Gets synced
     *
     * @return \Repull\Model\AvailabilityWriteResultSynced|null
     */
    public function getSynced(): ?\Repull\Model\AvailabilityWriteResultSynced
    {
        return $this->container['synced'];
    }

    /**
     * Sets synced
     *
     * @param \Repull\Model\AvailabilityWriteResultSynced|null $synced synced
     *
     * @return $this
     */
    public function setSynced(?\Repull\Model\AvailabilityWriteResultSynced $synced): static
    {
        if (is_null($synced)) {
            throw new InvalidArgumentException('non-nullable synced cannot be null');
        }
        $this->container['synced'] = $synced;

        return $this;
    }

    /**
     * Gets kept_closed
     *
     * @return \Repull\Model\KeptClosedNight[]|null
     */
    public function getKeptClosed(): ?array
    {
        return $this->container['kept_closed'];
    }

    /**
     * Sets kept_closed
     *
     * @param \Repull\Model\KeptClosedNight[]|null $kept_closed kept_closed
     *
     * @return $this
     */
    public function setKeptClosed(?array $kept_closed): static
    {
        if (is_null($kept_closed)) {
            throw new InvalidArgumentException('non-nullable kept_closed cannot be null');
        }
        $this->container['kept_closed'] = $kept_closed;

        return $this;
    }

    /**
     * Gets warning
     *
     * @return string|null
     */
    public function getWarning(): ?string
    {
        return $this->container['warning'];
    }

    /**
     * Sets warning
     *
     * @param string|null $warning warning
     *
     * @return $this
     */
    public function setWarning(?string $warning): static
    {
        if (is_null($warning)) {
            throw new InvalidArgumentException('non-nullable warning cannot be null');
        }
        $this->container['warning'] = $warning;

        return $this;
    }

    /**
     * Gets property_id
     *
     * @return string|null
     */
    public function getPropertyId(): ?string
    {
        return $this->container['property_id'];
    }

    /**
     * Sets property_id
     *
     * @param string|null $property_id property_id
     *
     * @return $this
     */
    public function setPropertyId(?string $property_id): static
    {
        if (is_null($property_id)) {
            throw new InvalidArgumentException('non-nullable property_id cannot be null');
        }
        $this->container['property_id'] = $property_id;

        return $this;
    }

    /**
     * Gets channel
     *
     * @return string|null
     */
    public function getChannel(): ?string
    {
        return $this->container['channel'];
    }

    /**
     * Sets channel
     *
     * @param string|null $channel channel
     *
     * @return $this
     */
    public function setChannel(?string $channel): static
    {
        if (is_null($channel)) {
            throw new InvalidArgumentException('non-nullable channel cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['channel'] = $channel;

        return $this;
    }

    /**
     * Gets hotel_id
     *
     * @return string|null
     */
    public function getHotelId(): ?string
    {
        return $this->container['hotel_id'];
    }

    /**
     * Sets hotel_id
     *
     * @param string|null $hotel_id hotel_id
     *
     * @return $this
     */
    public function setHotelId(?string $hotel_id): static
    {
        if (is_null($hotel_id)) {
            throw new InvalidArgumentException('non-nullable hotel_id cannot be null');
        }
        $this->container['hotel_id'] = $hotel_id;

        return $this;
    }

    /**
     * Gets room_id
     *
     * @return string|null
     */
    public function getRoomId(): ?string
    {
        return $this->container['room_id'];
    }

    /**
     * Sets room_id
     *
     * @param string|null $room_id room_id
     *
     * @return $this
     */
    public function setRoomId(?string $room_id): static
    {
        if (is_null($room_id)) {
            throw new InvalidArgumentException('non-nullable room_id cannot be null');
        }
        $this->container['room_id'] = $room_id;

        return $this;
    }

    /**
     * Gets rate_plan_id
     *
     * @return string|null
     */
    public function getRatePlanId(): ?string
    {
        return $this->container['rate_plan_id'];
    }

    /**
     * Sets rate_plan_id
     *
     * @param string|null $rate_plan_id rate_plan_id
     *
     * @return $this
     */
    public function setRatePlanId(?string $rate_plan_id): static
    {
        if (is_null($rate_plan_id)) {
            throw new InvalidArgumentException('non-nullable rate_plan_id cannot be null');
        }
        $this->container['rate_plan_id'] = $rate_plan_id;

        return $this;
    }

    /**
     * Gets pricing_model
     *
     * @return string|null
     */
    public function getPricingModel(): ?string
    {
        return $this->container['pricing_model'];
    }

    /**
     * Sets pricing_model
     *
     * @param string|null $pricing_model Expedia: how the property prices.
     *
     * @return $this
     */
    public function setPricingModel(?string $pricing_model): static
    {
        if (is_null($pricing_model)) {
            array_push($this->openAPINullablesSetToNull, 'pricing_model');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('pricing_model', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['pricing_model'] = $pricing_model;

        return $this;
    }

    /**
     * Gets ranges
     *
     * @return \Repull\Model\RatePlanAvailabilityWriteResultRangesInner[]|null
     */
    public function getRanges(): ?array
    {
        return $this->container['ranges'];
    }

    /**
     * Sets ranges
     *
     * @param \Repull\Model\RatePlanAvailabilityWriteResultRangesInner[]|null $ranges Expedia: each date range sent and whether Partner Central took it.
     *
     * @return $this
     */
    public function setRanges(?array $ranges): static
    {
        if (is_null($ranges)) {
            throw new InvalidArgumentException('non-nullable ranges cannot be null');
        }
        $this->container['ranges'] = $ranges;

        return $this;
    }

    /**
     * Gets mismatches
     *
     * @return \Repull\Model\RatePlanAvailabilityWriteResultMismatchesInner[]|null
     */
    public function getMismatches(): ?array
    {
        return $this->container['mismatches'];
    }

    /**
     * Sets mismatches
     *
     * @param \Repull\Model\RatePlanAvailabilityWriteResultMismatchesInner[]|null $mismatches Expedia: nights Partner Central reads back differently (`field` is `price`, `occupancyPrices.<guests>`, `minNights`, …; `got: null` = not in the read-back).
     *
     * @return $this
     */
    public function setMismatches(?array $mismatches): static
    {
        if (is_null($mismatches)) {
            throw new InvalidArgumentException('non-nullable mismatches cannot be null');
        }
        $this->container['mismatches'] = $mismatches;

        return $this;
    }

    /**
     * Gets applied
     *
     * @return string|null
     */
    public function getApplied(): ?string
    {
        return $this->container['applied'];
    }

    /**
     * Sets applied
     *
     * @param string|null $applied `verified`: read back, Booking.com holds what was sent. `acknowledged`: Booking.com took it and nothing was read back (`verify: false`, or rooms to sell). `unverified`: not read back. `mismatch`: read back and some nights differ. `partial`: one part landed and another did not. `rejected`: Booking.com refused it.
     *
     * @return $this
     */
    public function setApplied(?string $applied): static
    {
        if (is_null($applied)) {
            throw new InvalidArgumentException('non-nullable applied cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['applied'] = $applied;

        return $this;
    }

    /**
     * Gets rates
     *
     * @return array<string,mixed>|null
     */
    public function getRates(): ?array
    {
        return $this->container['rates'];
    }

    /**
     * Sets rates
     *
     * @param array<string,mixed>|null $rates The price write's report (when a price was sent): the same body `PUT /v1/channels/booking/availability` with `type: \"rates\"` returns.
     *
     * @return $this
     */
    public function setRates(?array $rates): static
    {
        if (is_null($rates)) {
            throw new InvalidArgumentException('non-nullable rates cannot be null');
        }
        $this->container['rates'] = $rates;

        return $this;
    }

    /**
     * Gets availability
     *
     * @return array<string,mixed>|null
     */
    public function getAvailability(): ?array
    {
        return $this->container['availability'];
    }

    /**
     * Sets availability
     *
     * @param array<string,mixed>|null $availability The rooms-to-sell and restriction write's report: the same body `PUT /v1/channels/booking/availability` with `type: \"availability\"` returns.
     *
     * @return $this
     */
    public function setAvailability(?array $availability): static
    {
        if (is_null($availability)) {
            throw new InvalidArgumentException('non-nullable availability cannot be null');
        }
        $this->container['availability'] = $availability;

        return $this;
    }

    /**
     * Gets success
     *
     * @return bool|null
     */
    public function getSuccess(): ?bool
    {
        return $this->container['success'];
    }

    /**
     * Sets success
     *
     * @param bool|null $success success
     *
     * @return $this
     */
    public function setSuccess(?bool $success): static
    {
        if (is_null($success)) {
            throw new InvalidArgumentException('non-nullable success cannot be null');
        }
        $this->container['success'] = $success;

        return $this;
    }

    /**
     * Gets pricing_model_set
     *
     * @return string|null
     */
    public function getPricingModelSet(): ?string
    {
        return $this->container['pricing_model_set'];
    }

    /**
     * Sets pricing_model_set
     *
     * @param string|null $pricing_model_set Present only when Airbnb refused the write because the listing had no pricing model, and Repull set this model (Full access only) and applied the write.
     *
     * @return $this
     */
    public function setPricingModelSet(?string $pricing_model_set): static
    {
        if (is_null($pricing_model_set)) {
            throw new InvalidArgumentException('non-nullable pricing_model_set cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['pricing_model_set'] = $pricing_model_set;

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


