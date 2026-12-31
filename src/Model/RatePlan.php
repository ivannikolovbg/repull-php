<?php
/**
 * RatePlan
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
 * RatePlan Class Doc Comment
 *
 * @description A Booking.com or Expedia rate plan.
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class RatePlan implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'RatePlan';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'id' => 'string',
        'channel' => 'string',
        'channel_rate_plan_id' => 'string',
        'name' => 'string',
        'type' => 'string',
        'active' => 'bool',
        'scope' => 'string',
        'property_id' => 'string',
        'derived' => '\Repull\Model\RatePlanDerived',
        'also_changed' => 'string[]',
        'also_created' => 'string[]',
        'already_existed' => 'bool',
        'cancellation_policy' => '\Repull\Model\RatePlanCancellationPolicy',
        'meal_plan' => 'string',
        'rooms' => '\Repull\Model\RatePlanRoomsInner[]',
        'pricing_type' => 'string',
        'pricing_model' => 'string',
        'occupancy_rules' => '\Repull\Model\RatePlanOccupancyRules',
        'pricing_type_change' => '\Repull\Model\RatePlanPricingTypeChange',
        'is_calendar_plan' => 'bool',
        'managed_by' => 'string',
        'warnings' => 'string[]',
        'expedia' => 'array<string,mixed>'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'id' => null,
        'channel' => null,
        'channel_rate_plan_id' => null,
        'name' => null,
        'type' => null,
        'active' => null,
        'scope' => null,
        'property_id' => null,
        'derived' => null,
        'also_changed' => null,
        'also_created' => null,
        'already_existed' => null,
        'cancellation_policy' => null,
        'meal_plan' => null,
        'rooms' => null,
        'pricing_type' => null,
        'pricing_model' => null,
        'occupancy_rules' => null,
        'pricing_type_change' => null,
        'is_calendar_plan' => null,
        'managed_by' => null,
        'warnings' => null,
        'expedia' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'id' => false,
        'channel' => false,
        'channel_rate_plan_id' => false,
        'name' => true,
        'type' => false,
        'active' => false,
        'scope' => false,
        'property_id' => false,
        'derived' => true,
        'also_changed' => false,
        'also_created' => false,
        'already_existed' => false,
        'cancellation_policy' => true,
        'meal_plan' => true,
        'rooms' => false,
        'pricing_type' => true,
        'pricing_model' => true,
        'occupancy_rules' => false,
        'pricing_type_change' => false,
        'is_calendar_plan' => false,
        'managed_by' => false,
        'warnings' => false,
        'expedia' => false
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
        'channel' => 'channel',
        'channel_rate_plan_id' => 'channelRatePlanId',
        'name' => 'name',
        'type' => 'type',
        'active' => 'active',
        'scope' => 'scope',
        'property_id' => 'propertyId',
        'derived' => 'derived',
        'also_changed' => 'alsoChanged',
        'also_created' => 'alsoCreated',
        'already_existed' => 'alreadyExisted',
        'cancellation_policy' => 'cancellationPolicy',
        'meal_plan' => 'mealPlan',
        'rooms' => 'rooms',
        'pricing_type' => 'pricingType',
        'pricing_model' => 'pricingModel',
        'occupancy_rules' => 'occupancyRules',
        'pricing_type_change' => 'pricingTypeChange',
        'is_calendar_plan' => 'isCalendarPlan',
        'managed_by' => 'managedBy',
        'warnings' => 'warnings',
        'expedia' => 'expedia'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'id' => 'setId',
        'channel' => 'setChannel',
        'channel_rate_plan_id' => 'setChannelRatePlanId',
        'name' => 'setName',
        'type' => 'setType',
        'active' => 'setActive',
        'scope' => 'setScope',
        'property_id' => 'setPropertyId',
        'derived' => 'setDerived',
        'also_changed' => 'setAlsoChanged',
        'also_created' => 'setAlsoCreated',
        'already_existed' => 'setAlreadyExisted',
        'cancellation_policy' => 'setCancellationPolicy',
        'meal_plan' => 'setMealPlan',
        'rooms' => 'setRooms',
        'pricing_type' => 'setPricingType',
        'pricing_model' => 'setPricingModel',
        'occupancy_rules' => 'setOccupancyRules',
        'pricing_type_change' => 'setPricingTypeChange',
        'is_calendar_plan' => 'setIsCalendarPlan',
        'managed_by' => 'setManagedBy',
        'warnings' => 'setWarnings',
        'expedia' => 'setExpedia'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'id' => 'getId',
        'channel' => 'getChannel',
        'channel_rate_plan_id' => 'getChannelRatePlanId',
        'name' => 'getName',
        'type' => 'getType',
        'active' => 'getActive',
        'scope' => 'getScope',
        'property_id' => 'getPropertyId',
        'derived' => 'getDerived',
        'also_changed' => 'getAlsoChanged',
        'also_created' => 'getAlsoCreated',
        'already_existed' => 'getAlreadyExisted',
        'cancellation_policy' => 'getCancellationPolicy',
        'meal_plan' => 'getMealPlan',
        'rooms' => 'getRooms',
        'pricing_type' => 'getPricingType',
        'pricing_model' => 'getPricingModel',
        'occupancy_rules' => 'getOccupancyRules',
        'pricing_type_change' => 'getPricingTypeChange',
        'is_calendar_plan' => 'getIsCalendarPlan',
        'managed_by' => 'getManagedBy',
        'warnings' => 'getWarnings',
        'expedia' => 'getExpedia'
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
    public const TYPE_STANDALONE = 'standalone';
    public const TYPE_DERIVED = 'derived';
    public const SCOPE_PROPERTY = 'property';
    public const SCOPE_ROOM_TYPE = 'room_type';
    public const MEAL_PLAN_NONE = 'none';
    public const MEAL_PLAN_BREAKFAST = 'breakfast';
    public const MEAL_PLAN_HALF_BOARD = 'half_board';
    public const MEAL_PLAN_FULL_BOARD = 'full_board';
    public const MEAL_PLAN_ALL_INCLUSIVE = 'all_inclusive';
    public const MEAL_PLAN_LUNCH = 'lunch';
    public const MEAL_PLAN_DINNER = 'dinner';
    public const MEAL_PLAN_BREAKFAST_AND_LUNCH = 'breakfast_and_lunch';
    public const MEAL_PLAN_LUNCH_AND_DINNER = 'lunch_and_dinner';
    public const PRICING_TYPE_STANDARD = 'standard';
    public const PRICING_TYPE_RLO = 'rlo';
    public const PRICING_TYPE_OBP = 'obp';
    public const PRICING_TYPE_LOS = 'los';
    public const PRICING_TYPE_MIXED = 'mixed';
    public const PRICING_MODEL_PER_DAY = 'per_day';
    public const PRICING_MODEL_OCCUPANCY_BASED = 'occupancy_based';
    public const MANAGED_BY_API = 'api';
    public const MANAGED_BY_CHANNEL = 'channel';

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
    public static function getTypeAllowableValues()
    {
        return [
            self::TYPE_STANDALONE,
            self::TYPE_DERIVED,
        ];
    }

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getScopeAllowableValues()
    {
        return [
            self::SCOPE_PROPERTY,
            self::SCOPE_ROOM_TYPE,
        ];
    }

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getMealPlanAllowableValues()
    {
        return [
            self::MEAL_PLAN_NONE,
            self::MEAL_PLAN_BREAKFAST,
            self::MEAL_PLAN_HALF_BOARD,
            self::MEAL_PLAN_FULL_BOARD,
            self::MEAL_PLAN_ALL_INCLUSIVE,
            self::MEAL_PLAN_LUNCH,
            self::MEAL_PLAN_DINNER,
            self::MEAL_PLAN_BREAKFAST_AND_LUNCH,
            self::MEAL_PLAN_LUNCH_AND_DINNER,
        ];
    }

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getPricingTypeAllowableValues()
    {
        return [
            self::PRICING_TYPE_STANDARD,
            self::PRICING_TYPE_RLO,
            self::PRICING_TYPE_OBP,
            self::PRICING_TYPE_LOS,
            self::PRICING_TYPE_MIXED,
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
    public static function getManagedByAllowableValues()
    {
        return [
            self::MANAGED_BY_API,
            self::MANAGED_BY_CHANNEL,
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
        $this->setIfExists('channel', $data ?? [], null);
        $this->setIfExists('channel_rate_plan_id', $data ?? [], null);
        $this->setIfExists('name', $data ?? [], null);
        $this->setIfExists('type', $data ?? [], null);
        $this->setIfExists('active', $data ?? [], null);
        $this->setIfExists('scope', $data ?? [], null);
        $this->setIfExists('property_id', $data ?? [], null);
        $this->setIfExists('derived', $data ?? [], null);
        $this->setIfExists('also_changed', $data ?? [], null);
        $this->setIfExists('also_created', $data ?? [], null);
        $this->setIfExists('already_existed', $data ?? [], null);
        $this->setIfExists('cancellation_policy', $data ?? [], null);
        $this->setIfExists('meal_plan', $data ?? [], null);
        $this->setIfExists('rooms', $data ?? [], null);
        $this->setIfExists('pricing_type', $data ?? [], null);
        $this->setIfExists('pricing_model', $data ?? [], null);
        $this->setIfExists('occupancy_rules', $data ?? [], null);
        $this->setIfExists('pricing_type_change', $data ?? [], null);
        $this->setIfExists('is_calendar_plan', $data ?? [], null);
        $this->setIfExists('managed_by', $data ?? [], null);
        $this->setIfExists('warnings', $data ?? [], null);
        $this->setIfExists('expedia', $data ?? [], null);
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

        $allowedValues = self::getTypeAllowableValues();
        if (!is_null($this->container['type']) && !in_array($this->container['type'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'type', must be one of '%s'",
                $this->container['type'],
                implode("', '", $allowedValues)
            );
        }

        $allowedValues = self::getScopeAllowableValues();
        if (!is_null($this->container['scope']) && !in_array($this->container['scope'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'scope', must be one of '%s'",
                $this->container['scope'],
                implode("', '", $allowedValues)
            );
        }

        $allowedValues = self::getMealPlanAllowableValues();
        if (!is_null($this->container['meal_plan']) && !in_array($this->container['meal_plan'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'meal_plan', must be one of '%s'",
                $this->container['meal_plan'],
                implode("', '", $allowedValues)
            );
        }

        $allowedValues = self::getPricingTypeAllowableValues();
        if (!is_null($this->container['pricing_type']) && !in_array($this->container['pricing_type'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'pricing_type', must be one of '%s'",
                $this->container['pricing_type'],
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

        $allowedValues = self::getManagedByAllowableValues();
        if (!is_null($this->container['managed_by']) && !in_array($this->container['managed_by'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'managed_by', must be one of '%s'",
                $this->container['managed_by'],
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
     * @param string|null $id Channel and channel id. The same value as `financials.ratePlan.id` on reservations.
     *
     * @return $this
     */
    public function setId(?string $id): static
    {
        if (is_null($id)) {
            throw new InvalidArgumentException('non-nullable id cannot be null');
        }
        $this->container['id'] = $id;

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
     * Gets channel_rate_plan_id
     *
     * @return string|null
     */
    public function getChannelRatePlanId(): ?string
    {
        return $this->container['channel_rate_plan_id'];
    }

    /**
     * Sets channel_rate_plan_id
     *
     * @param string|null $channel_rate_plan_id The id on the channel (Booking.com: the `rateId` of availability writes).
     *
     * @return $this
     */
    public function setChannelRatePlanId(?string $channel_rate_plan_id): static
    {
        if (is_null($channel_rate_plan_id)) {
            throw new InvalidArgumentException('non-nullable channel_rate_plan_id cannot be null');
        }
        $this->container['channel_rate_plan_id'] = $channel_rate_plan_id;

        return $this;
    }

    /**
     * Gets name
     *
     * @return string|null
     */
    public function getName(): ?string
    {
        return $this->container['name'];
    }

    /**
     * Sets name
     *
     * @param string|null $name name
     *
     * @return $this
     */
    public function setName(?string $name): static
    {
        if (is_null($name)) {
            array_push($this->openAPINullablesSetToNull, 'name');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('name', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['name'] = $name;

        return $this;
    }

    /**
     * Gets type
     *
     * @return string|null
     */
    public function getType(): ?string
    {
        return $this->container['type'];
    }

    /**
     * Sets type
     *
     * @param string|null $type type
     *
     * @return $this
     */
    public function setType(?string $type): static
    {
        if (is_null($type)) {
            throw new InvalidArgumentException('non-nullable type cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['type'] = $type;

        return $this;
    }

    /**
     * Gets active
     *
     * @return bool|null
     */
    public function getActive(): ?bool
    {
        return $this->container['active'];
    }

    /**
     * Sets active
     *
     * @param bool|null $active active
     *
     * @return $this
     */
    public function setActive(?bool $active): static
    {
        if (is_null($active)) {
            throw new InvalidArgumentException('non-nullable active cannot be null');
        }
        $this->container['active'] = $active;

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
     * @param string|null $scope Booking.com plans belong to the property and are sold on the rooms in `rooms`; Expedia plans belong to one room type.
     *
     * @return $this
     */
    public function setScope(?string $scope): static
    {
        if (is_null($scope)) {
            throw new InvalidArgumentException('non-nullable scope cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['scope'] = $scope;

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
     * @param string|null $property_id Booking.com Hotel ID / Expedia property id.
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
     * Gets derived
     *
     * @return \Repull\Model\RatePlanDerived|null
     */
    public function getDerived(): ?\Repull\Model\RatePlanDerived
    {
        return $this->container['derived'];
    }

    /**
     * Sets derived
     *
     * @param \Repull\Model\RatePlanDerived|null $derived derived
     *
     * @return $this
     */
    public function setDerived(?\Repull\Model\RatePlanDerived $derived): static
    {
        if (is_null($derived)) {
            array_push($this->openAPINullablesSetToNull, 'derived');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('derived', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['derived'] = $derived;

        return $this;
    }

    /**
     * Gets also_changed
     *
     * @return string[]|null
     */
    public function getAlsoChanged(): ?array
    {
        return $this->container['also_changed'];
    }

    /**
     * Sets also_changed
     *
     * @param string[]|null $also_changed Expedia, only on the answer to a derived-plan write that changed the discount: the other plans of the same kind on the room type, which Partner Central moved to the same discount.
     *
     * @return $this
     */
    public function setAlsoChanged(?array $also_changed): static
    {
        if (is_null($also_changed)) {
            throw new InvalidArgumentException('non-nullable also_changed cannot be null');
        }
        $this->container['also_changed'] = $also_changed;

        return $this;
    }

    /**
     * Gets also_created
     *
     * @return string[]|null
     */
    public function getAlsoCreated(): ?array
    {
        return $this->container['also_created'];
    }

    /**
     * Sets also_created
     *
     * @param string[]|null $also_created Expedia, only on the answer to a create of a `non_refundable` derived plan: the other plans Partner Central made with it (the non-refundable copy of the room type's package plan).
     *
     * @return $this
     */
    public function setAlsoCreated(?array $also_created): static
    {
        if (is_null($also_created)) {
            throw new InvalidArgumentException('non-nullable also_created cannot be null');
        }
        $this->container['also_created'] = $also_created;

        return $this;
    }

    /**
     * Gets already_existed
     *
     * @return bool|null
     */
    public function getAlreadyExisted(): ?bool
    {
        return $this->container['already_existed'];
    }

    /**
     * Sets already_existed
     *
     * @param bool|null $already_existed Expedia, only on the answer to a derived-plan create that Partner Central already held at that discount (a retried request): the existing plan is returned with `200` and nothing was written.
     *
     * @return $this
     */
    public function setAlreadyExisted(?bool $already_existed): static
    {
        if (is_null($already_existed)) {
            throw new InvalidArgumentException('non-nullable already_existed cannot be null');
        }
        $this->container['already_existed'] = $already_existed;

        return $this;
    }

    /**
     * Gets cancellation_policy
     *
     * @return \Repull\Model\RatePlanCancellationPolicy|null
     */
    public function getCancellationPolicy(): ?\Repull\Model\RatePlanCancellationPolicy
    {
        return $this->container['cancellation_policy'];
    }

    /**
     * Sets cancellation_policy
     *
     * @param \Repull\Model\RatePlanCancellationPolicy|null $cancellation_policy cancellation_policy
     *
     * @return $this
     */
    public function setCancellationPolicy(?\Repull\Model\RatePlanCancellationPolicy $cancellation_policy): static
    {
        if (is_null($cancellation_policy)) {
            array_push($this->openAPINullablesSetToNull, 'cancellation_policy');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('cancellation_policy', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['cancellation_policy'] = $cancellation_policy;

        return $this;
    }

    /**
     * Gets meal_plan
     *
     * @return string|null
     */
    public function getMealPlan(): ?string
    {
        return $this->container['meal_plan'];
    }

    /**
     * Sets meal_plan
     *
     * @param string|null $meal_plan meal_plan
     *
     * @return $this
     */
    public function setMealPlan(?string $meal_plan): static
    {
        if (is_null($meal_plan)) {
            array_push($this->openAPINullablesSetToNull, 'meal_plan');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('meal_plan', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['meal_plan'] = $meal_plan;

        return $this;
    }

    /**
     * Gets rooms
     *
     * @return \Repull\Model\RatePlanRoomsInner[]|null
     */
    public function getRooms(): ?array
    {
        return $this->container['rooms'];
    }

    /**
     * Sets rooms
     *
     * @param \Repull\Model\RatePlanRoomsInner[]|null $rooms rooms
     *
     * @return $this
     */
    public function setRooms(?array $rooms): static
    {
        if (is_null($rooms)) {
            throw new InvalidArgumentException('non-nullable rooms cannot be null');
        }
        $this->container['rooms'] = $rooms;

        return $this;
    }

    /**
     * Gets pricing_type
     *
     * @return string|null
     */
    public function getPricingType(): ?string
    {
        return $this->container['pricing_type'];
    }

    /**
     * Sets pricing_type
     *
     * @param string|null $pricing_type Booking.com: the pricing type of the plan's room-rates; `mixed` when its rooms differ, null when it is sold on none. Change it with PATCH `pricingType`.
     *
     * @return $this
     */
    public function setPricingType(?string $pricing_type): static
    {
        if (is_null($pricing_type)) {
            array_push($this->openAPINullablesSetToNull, 'pricing_type');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('pricing_type', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['pricing_type'] = $pricing_type;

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
     * @param string|null $pricing_model Expedia: how the property prices — `per_day` (one rate per night for the guests the plan includes) or `occupancy_based` (a rate per guest count: `occupancyPrices` on `PUT /v1/availability/{propertyId}`). Set per property in Partner Central. Null when Partner Central did not say.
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
     * Gets occupancy_rules
     *
     * @return \Repull\Model\RatePlanOccupancyRules|null
     */
    public function getOccupancyRules(): ?\Repull\Model\RatePlanOccupancyRules
    {
        return $this->container['occupancy_rules'];
    }

    /**
     * Sets occupancy_rules
     *
     * @param \Repull\Model\RatePlanOccupancyRules|null $occupancy_rules occupancy_rules
     *
     * @return $this
     */
    public function setOccupancyRules(?\Repull\Model\RatePlanOccupancyRules $occupancy_rules): static
    {
        if (is_null($occupancy_rules)) {
            throw new InvalidArgumentException('non-nullable occupancy_rules cannot be null');
        }
        $this->container['occupancy_rules'] = $occupancy_rules;

        return $this;
    }

    /**
     * Gets pricing_type_change
     *
     * @return \Repull\Model\RatePlanPricingTypeChange|null
     */
    public function getPricingTypeChange(): ?\Repull\Model\RatePlanPricingTypeChange
    {
        return $this->container['pricing_type_change'];
    }

    /**
     * Sets pricing_type_change
     *
     * @param \Repull\Model\RatePlanPricingTypeChange|null $pricing_type_change pricing_type_change
     *
     * @return $this
     */
    public function setPricingTypeChange(?\Repull\Model\RatePlanPricingTypeChange $pricing_type_change): static
    {
        if (is_null($pricing_type_change)) {
            throw new InvalidArgumentException('non-nullable pricing_type_change cannot be null');
        }
        $this->container['pricing_type_change'] = $pricing_type_change;

        return $this;
    }

    /**
     * Gets is_calendar_plan
     *
     * @return bool|null
     */
    public function getIsCalendarPlan(): ?bool
    {
        return $this->container['is_calendar_plan'];
    }

    /**
     * Sets is_calendar_plan
     *
     * @param bool|null $is_calendar_plan The plan the listing calendar prices. It can't be deactivated, unlinked or made derived.
     *
     * @return $this
     */
    public function setIsCalendarPlan(?bool $is_calendar_plan): static
    {
        if (is_null($is_calendar_plan)) {
            throw new InvalidArgumentException('non-nullable is_calendar_plan cannot be null');
        }
        $this->container['is_calendar_plan'] = $is_calendar_plan;

        return $this;
    }

    /**
     * Gets managed_by
     *
     * @return string|null
     */
    public function getManagedBy(): ?string
    {
        return $this->container['managed_by'];
    }

    /**
     * Sets managed_by
     *
     * @param string|null $managed_by `api`: created through the API. `channel`: made on the channel (Extranet, Partner Central) or the listing's own plan.
     *
     * @return $this
     */
    public function setManagedBy(?string $managed_by): static
    {
        if (is_null($managed_by)) {
            throw new InvalidArgumentException('non-nullable managed_by cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['managed_by'] = $managed_by;

        return $this;
    }

    /**
     * Gets warnings
     *
     * @return string[]|null
     */
    public function getWarnings(): ?array
    {
        return $this->container['warnings'];
    }

    /**
     * Sets warnings
     *
     * @param string[]|null $warnings warnings
     *
     * @return $this
     */
    public function setWarnings(?array $warnings): static
    {
        if (is_null($warnings)) {
            throw new InvalidArgumentException('non-nullable warnings cannot be null');
        }
        $this->container['warnings'] = $warnings;

        return $this;
    }

    /**
     * Gets expedia
     *
     * @return array<string,mixed>|null
     */
    public function getExpedia(): ?array
    {
        return $this->container['expedia'];
    }

    /**
     * Sets expedia
     *
     * @param array<string,mixed>|null $expedia Expedia only: the plan as Partner Central states it.
     *
     * @return $this
     */
    public function setExpedia(?array $expedia): static
    {
        if (is_null($expedia)) {
            throw new InvalidArgumentException('non-nullable expedia cannot be null');
        }
        $this->container['expedia'] = $expedia;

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


