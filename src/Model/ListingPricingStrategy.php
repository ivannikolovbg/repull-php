<?php
/**
 * ListingPricingStrategy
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
 * ListingPricingStrategy Class Doc Comment
 *
 * @description Strategy that constrains the Atlas pricing model for one listing.
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class ListingPricingStrategy implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'ListingPricingStrategy';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'id' => 'string',
        'listing_id' => 'string',
        'customer_id' => 'string',
        'mode' => 'string',
        'min_price' => 'float',
        'max_price' => 'float',
        'max_daily_change_pct' => 'float',
        'weekend_markup_pct' => 'float',
        'day_of_week_multipliers' => 'array<string,float>',
        'target_occupancy_pct' => 'float',
        'target_monthly_revenue' => 'float',
        'owner_min_monthly_payout' => 'float',
        'comp_position_target' => 'string',
        'comp_adjust_pct' => 'float',
        'event_boost_enabled' => 'bool',
        'event_boost_max_pct' => 'float',
        'is_default' => 'bool'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'id' => null,
        'listing_id' => null,
        'customer_id' => null,
        'mode' => null,
        'min_price' => null,
        'max_price' => null,
        'max_daily_change_pct' => null,
        'weekend_markup_pct' => null,
        'day_of_week_multipliers' => null,
        'target_occupancy_pct' => null,
        'target_monthly_revenue' => null,
        'owner_min_monthly_payout' => null,
        'comp_position_target' => null,
        'comp_adjust_pct' => null,
        'event_boost_enabled' => null,
        'event_boost_max_pct' => null,
        'is_default' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'id' => true,
        'listing_id' => false,
        'customer_id' => false,
        'mode' => false,
        'min_price' => true,
        'max_price' => true,
        'max_daily_change_pct' => false,
        'weekend_markup_pct' => true,
        'day_of_week_multipliers' => false,
        'target_occupancy_pct' => true,
        'target_monthly_revenue' => true,
        'owner_min_monthly_payout' => true,
        'comp_position_target' => false,
        'comp_adjust_pct' => false,
        'event_boost_enabled' => false,
        'event_boost_max_pct' => false,
        'is_default' => false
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
        'customer_id' => 'customerId',
        'mode' => 'mode',
        'min_price' => 'minPrice',
        'max_price' => 'maxPrice',
        'max_daily_change_pct' => 'maxDailyChangePct',
        'weekend_markup_pct' => 'weekendMarkupPct',
        'day_of_week_multipliers' => 'dayOfWeekMultipliers',
        'target_occupancy_pct' => 'targetOccupancyPct',
        'target_monthly_revenue' => 'targetMonthlyRevenue',
        'owner_min_monthly_payout' => 'ownerMinMonthlyPayout',
        'comp_position_target' => 'compPositionTarget',
        'comp_adjust_pct' => 'compAdjustPct',
        'event_boost_enabled' => 'eventBoostEnabled',
        'event_boost_max_pct' => 'eventBoostMaxPct',
        'is_default' => 'isDefault'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'id' => 'setId',
        'listing_id' => 'setListingId',
        'customer_id' => 'setCustomerId',
        'mode' => 'setMode',
        'min_price' => 'setMinPrice',
        'max_price' => 'setMaxPrice',
        'max_daily_change_pct' => 'setMaxDailyChangePct',
        'weekend_markup_pct' => 'setWeekendMarkupPct',
        'day_of_week_multipliers' => 'setDayOfWeekMultipliers',
        'target_occupancy_pct' => 'setTargetOccupancyPct',
        'target_monthly_revenue' => 'setTargetMonthlyRevenue',
        'owner_min_monthly_payout' => 'setOwnerMinMonthlyPayout',
        'comp_position_target' => 'setCompPositionTarget',
        'comp_adjust_pct' => 'setCompAdjustPct',
        'event_boost_enabled' => 'setEventBoostEnabled',
        'event_boost_max_pct' => 'setEventBoostMaxPct',
        'is_default' => 'setIsDefault'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'id' => 'getId',
        'listing_id' => 'getListingId',
        'customer_id' => 'getCustomerId',
        'mode' => 'getMode',
        'min_price' => 'getMinPrice',
        'max_price' => 'getMaxPrice',
        'max_daily_change_pct' => 'getMaxDailyChangePct',
        'weekend_markup_pct' => 'getWeekendMarkupPct',
        'day_of_week_multipliers' => 'getDayOfWeekMultipliers',
        'target_occupancy_pct' => 'getTargetOccupancyPct',
        'target_monthly_revenue' => 'getTargetMonthlyRevenue',
        'owner_min_monthly_payout' => 'getOwnerMinMonthlyPayout',
        'comp_position_target' => 'getCompPositionTarget',
        'comp_adjust_pct' => 'getCompAdjustPct',
        'event_boost_enabled' => 'getEventBoostEnabled',
        'event_boost_max_pct' => 'getEventBoostMaxPct',
        'is_default' => 'getIsDefault'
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

    public const MODE_RECOMMEND = 'recommend';
    public const MODE_AUTO = 'auto';
    public const COMP_POSITION_TARGET_BELOW = 'below';
    public const COMP_POSITION_TARGET_MATCH = 'match';
    public const COMP_POSITION_TARGET_ABOVE = 'above';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getModeAllowableValues()
    {
        return [
            self::MODE_RECOMMEND,
            self::MODE_AUTO,
        ];
    }

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getCompPositionTargetAllowableValues()
    {
        return [
            self::COMP_POSITION_TARGET_BELOW,
            self::COMP_POSITION_TARGET_MATCH,
            self::COMP_POSITION_TARGET_ABOVE,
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
        $this->setIfExists('customer_id', $data ?? [], null);
        $this->setIfExists('mode', $data ?? [], null);
        $this->setIfExists('min_price', $data ?? [], null);
        $this->setIfExists('max_price', $data ?? [], null);
        $this->setIfExists('max_daily_change_pct', $data ?? [], 15);
        $this->setIfExists('weekend_markup_pct', $data ?? [], null);
        $this->setIfExists('day_of_week_multipliers', $data ?? [], null);
        $this->setIfExists('target_occupancy_pct', $data ?? [], null);
        $this->setIfExists('target_monthly_revenue', $data ?? [], null);
        $this->setIfExists('owner_min_monthly_payout', $data ?? [], null);
        $this->setIfExists('comp_position_target', $data ?? [], 'match');
        $this->setIfExists('comp_adjust_pct', $data ?? [], 0);
        $this->setIfExists('event_boost_enabled', $data ?? [], true);
        $this->setIfExists('event_boost_max_pct', $data ?? [], 30);
        $this->setIfExists('is_default', $data ?? [], null);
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

        $allowedValues = self::getModeAllowableValues();
        if (!is_null($this->container['mode']) && !in_array($this->container['mode'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'mode', must be one of '%s'",
                $this->container['mode'],
                implode("', '", $allowedValues)
            );
        }

        $allowedValues = self::getCompPositionTargetAllowableValues();
        if (!is_null($this->container['comp_position_target']) && !in_array($this->container['comp_position_target'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'comp_position_target', must be one of '%s'",
                $this->container['comp_position_target'],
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
     * Gets id
     *
     * @return string|null
     */
    public function getId(): ?string
    {
        return $this->container['id'];
    }

    /**
     * Sets id
     *
     * @param string|null $id id
     *
     * @return $this
     */
    public function setId(?string $id): static
    {
        if (is_null($id)) {
            array_push($this->openAPINullablesSetToNull, 'id');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('id', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['id'] = $id;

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
     * @param string|null $listing_id listing_id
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
     * Gets customer_id
     *
     * @return string|null
     */
    public function getCustomerId(): ?string
    {
        return $this->container['customer_id'];
    }

    /**
     * Sets customer_id
     *
     * @param string|null $customer_id customer_id
     *
     * @return $this
     */
    public function setCustomerId(?string $customer_id): static
    {
        if (is_null($customer_id)) {
            throw new InvalidArgumentException('non-nullable customer_id cannot be null');
        }
        $this->container['customer_id'] = $customer_id;

        return $this;
    }

    /**
     * Gets mode
     *
     * @return string|null
     */
    public function getMode(): ?string
    {
        return $this->container['mode'];
    }

    /**
     * Sets mode
     *
     * @param string|null $mode `recommend` surfaces suggestions; `auto` applies them on the next sync.
     *
     * @return $this
     */
    public function setMode(?string $mode): static
    {
        if (is_null($mode)) {
            throw new InvalidArgumentException('non-nullable mode cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['mode'] = $mode;

        return $this;
    }

    /**
     * Gets min_price
     *
     * @return float|null
     */
    public function getMinPrice(): ?float
    {
        return $this->container['min_price'];
    }

    /**
     * Sets min_price
     *
     * @param float|null $min_price min_price
     *
     * @return $this
     */
    public function setMinPrice(?float $min_price): static
    {
        if (is_null($min_price)) {
            array_push($this->openAPINullablesSetToNull, 'min_price');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('min_price', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['min_price'] = $min_price;

        return $this;
    }

    /**
     * Gets max_price
     *
     * @return float|null
     */
    public function getMaxPrice(): ?float
    {
        return $this->container['max_price'];
    }

    /**
     * Sets max_price
     *
     * @param float|null $max_price max_price
     *
     * @return $this
     */
    public function setMaxPrice(?float $max_price): static
    {
        if (is_null($max_price)) {
            array_push($this->openAPINullablesSetToNull, 'max_price');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('max_price', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['max_price'] = $max_price;

        return $this;
    }

    /**
     * Gets max_daily_change_pct
     *
     * @return float|null
     */
    public function getMaxDailyChangePct(): ?float
    {
        return $this->container['max_daily_change_pct'];
    }

    /**
     * Sets max_daily_change_pct
     *
     * @param float|null $max_daily_change_pct Max day-over-day swing in %.
     *
     * @return $this
     */
    public function setMaxDailyChangePct(?float $max_daily_change_pct): static
    {
        if (is_null($max_daily_change_pct)) {
            throw new InvalidArgumentException('non-nullable max_daily_change_pct cannot be null');
        }
        $this->container['max_daily_change_pct'] = $max_daily_change_pct;

        return $this;
    }

    /**
     * Gets weekend_markup_pct
     *
     * @return float|null
     */
    public function getWeekendMarkupPct(): ?float
    {
        return $this->container['weekend_markup_pct'];
    }

    /**
     * Sets weekend_markup_pct
     *
     * @param float|null $weekend_markup_pct % bump applied on Fri/Sat.
     *
     * @return $this
     */
    public function setWeekendMarkupPct(?float $weekend_markup_pct): static
    {
        if (is_null($weekend_markup_pct)) {
            array_push($this->openAPINullablesSetToNull, 'weekend_markup_pct');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('weekend_markup_pct', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['weekend_markup_pct'] = $weekend_markup_pct;

        return $this;
    }

    /**
     * Gets day_of_week_multipliers
     *
     * @return array<string,float>|null
     */
    public function getDayOfWeekMultipliers(): ?array
    {
        return $this->container['day_of_week_multipliers'];
    }

    /**
     * Sets day_of_week_multipliers
     *
     * @param array<string,float>|null $day_of_week_multipliers Multiplier per ISO weekday key (0..6).
     *
     * @return $this
     */
    public function setDayOfWeekMultipliers(?array $day_of_week_multipliers): static
    {
        if (is_null($day_of_week_multipliers)) {
            throw new InvalidArgumentException('non-nullable day_of_week_multipliers cannot be null');
        }
        $this->container['day_of_week_multipliers'] = $day_of_week_multipliers;

        return $this;
    }

    /**
     * Gets target_occupancy_pct
     *
     * @return float|null
     */
    public function getTargetOccupancyPct(): ?float
    {
        return $this->container['target_occupancy_pct'];
    }

    /**
     * Sets target_occupancy_pct
     *
     * @param float|null $target_occupancy_pct target_occupancy_pct
     *
     * @return $this
     */
    public function setTargetOccupancyPct(?float $target_occupancy_pct): static
    {
        if (is_null($target_occupancy_pct)) {
            array_push($this->openAPINullablesSetToNull, 'target_occupancy_pct');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('target_occupancy_pct', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['target_occupancy_pct'] = $target_occupancy_pct;

        return $this;
    }

    /**
     * Gets target_monthly_revenue
     *
     * @return float|null
     */
    public function getTargetMonthlyRevenue(): ?float
    {
        return $this->container['target_monthly_revenue'];
    }

    /**
     * Sets target_monthly_revenue
     *
     * @param float|null $target_monthly_revenue target_monthly_revenue
     *
     * @return $this
     */
    public function setTargetMonthlyRevenue(?float $target_monthly_revenue): static
    {
        if (is_null($target_monthly_revenue)) {
            array_push($this->openAPINullablesSetToNull, 'target_monthly_revenue');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('target_monthly_revenue', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['target_monthly_revenue'] = $target_monthly_revenue;

        return $this;
    }

    /**
     * Gets owner_min_monthly_payout
     *
     * @return float|null
     */
    public function getOwnerMinMonthlyPayout(): ?float
    {
        return $this->container['owner_min_monthly_payout'];
    }

    /**
     * Sets owner_min_monthly_payout
     *
     * @param float|null $owner_min_monthly_payout owner_min_monthly_payout
     *
     * @return $this
     */
    public function setOwnerMinMonthlyPayout(?float $owner_min_monthly_payout): static
    {
        if (is_null($owner_min_monthly_payout)) {
            array_push($this->openAPINullablesSetToNull, 'owner_min_monthly_payout');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('owner_min_monthly_payout', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['owner_min_monthly_payout'] = $owner_min_monthly_payout;

        return $this;
    }

    /**
     * Gets comp_position_target
     *
     * @return string|null
     */
    public function getCompPositionTarget(): ?string
    {
        return $this->container['comp_position_target'];
    }

    /**
     * Sets comp_position_target
     *
     * @param string|null $comp_position_target comp_position_target
     *
     * @return $this
     */
    public function setCompPositionTarget(?string $comp_position_target): static
    {
        if (is_null($comp_position_target)) {
            throw new InvalidArgumentException('non-nullable comp_position_target cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['comp_position_target'] = $comp_position_target;

        return $this;
    }

    /**
     * Gets comp_adjust_pct
     *
     * @return float|null
     */
    public function getCompAdjustPct(): ?float
    {
        return $this->container['comp_adjust_pct'];
    }

    /**
     * Sets comp_adjust_pct
     *
     * @param float|null $comp_adjust_pct Extra adjustment vs comp median (-30..+30).
     *
     * @return $this
     */
    public function setCompAdjustPct(?float $comp_adjust_pct): static
    {
        if (is_null($comp_adjust_pct)) {
            throw new InvalidArgumentException('non-nullable comp_adjust_pct cannot be null');
        }
        $this->container['comp_adjust_pct'] = $comp_adjust_pct;

        return $this;
    }

    /**
     * Gets event_boost_enabled
     *
     * @return bool|null
     */
    public function getEventBoostEnabled(): ?bool
    {
        return $this->container['event_boost_enabled'];
    }

    /**
     * Sets event_boost_enabled
     *
     * @param bool|null $event_boost_enabled event_boost_enabled
     *
     * @return $this
     */
    public function setEventBoostEnabled(?bool $event_boost_enabled): static
    {
        if (is_null($event_boost_enabled)) {
            throw new InvalidArgumentException('non-nullable event_boost_enabled cannot be null');
        }
        $this->container['event_boost_enabled'] = $event_boost_enabled;

        return $this;
    }

    /**
     * Gets event_boost_max_pct
     *
     * @return float|null
     */
    public function getEventBoostMaxPct(): ?float
    {
        return $this->container['event_boost_max_pct'];
    }

    /**
     * Sets event_boost_max_pct
     *
     * @param float|null $event_boost_max_pct event_boost_max_pct
     *
     * @return $this
     */
    public function setEventBoostMaxPct(?float $event_boost_max_pct): static
    {
        if (is_null($event_boost_max_pct)) {
            throw new InvalidArgumentException('non-nullable event_boost_max_pct cannot be null');
        }
        $this->container['event_boost_max_pct'] = $event_boost_max_pct;

        return $this;
    }

    /**
     * Gets is_default
     *
     * @return bool|null
     */
    public function getIsDefault(): ?bool
    {
        return $this->container['is_default'];
    }

    /**
     * Sets is_default
     *
     * @param bool|null $is_default true when no row exists yet and the response is server-side defaults.
     *
     * @return $this
     */
    public function setIsDefault(?bool $is_default): static
    {
        if (is_null($is_default)) {
            throw new InvalidArgumentException('non-nullable is_default cannot be null');
        }
        $this->container['is_default'] = $is_default;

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


