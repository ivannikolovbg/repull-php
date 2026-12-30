<?php
/**
 * RatePlanUpdateRequest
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
 * RatePlanUpdateRequest Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class RatePlanUpdateRequest implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'RatePlanUpdateRequest';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'name' => 'string',
        'derived' => '\Repull\Model\RatePlanUpdateRequestDerived',
        'meal_plan' => 'string',
        'cancellation_policy' => 'string',
        'listing_ids' => 'int[]',
        'active' => 'bool',
        'property_id' => 'string',
        'pricing_type' => 'string',
        'max_occupancy' => 'int',
        'confirm' => 'bool',
        'occupancy_rules' => '\Repull\Model\RatePlanUpdateRequestOccupancyRules',
        'verify' => 'bool'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'name' => null,
        'derived' => null,
        'meal_plan' => null,
        'cancellation_policy' => null,
        'listing_ids' => null,
        'active' => null,
        'property_id' => null,
        'pricing_type' => null,
        'max_occupancy' => null,
        'confirm' => null,
        'occupancy_rules' => null,
        'verify' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'name' => false,
        'derived' => false,
        'meal_plan' => false,
        'cancellation_policy' => false,
        'listing_ids' => false,
        'active' => false,
        'property_id' => false,
        'pricing_type' => false,
        'max_occupancy' => false,
        'confirm' => false,
        'occupancy_rules' => false,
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
        'name' => 'name',
        'derived' => 'derived',
        'meal_plan' => 'mealPlan',
        'cancellation_policy' => 'cancellationPolicy',
        'listing_ids' => 'listingIds',
        'active' => 'active',
        'property_id' => 'propertyId',
        'pricing_type' => 'pricingType',
        'max_occupancy' => 'maxOccupancy',
        'confirm' => 'confirm',
        'occupancy_rules' => 'occupancyRules',
        'verify' => 'verify'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'name' => 'setName',
        'derived' => 'setDerived',
        'meal_plan' => 'setMealPlan',
        'cancellation_policy' => 'setCancellationPolicy',
        'listing_ids' => 'setListingIds',
        'active' => 'setActive',
        'property_id' => 'setPropertyId',
        'pricing_type' => 'setPricingType',
        'max_occupancy' => 'setMaxOccupancy',
        'confirm' => 'setConfirm',
        'occupancy_rules' => 'setOccupancyRules',
        'verify' => 'setVerify'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'name' => 'getName',
        'derived' => 'getDerived',
        'meal_plan' => 'getMealPlan',
        'cancellation_policy' => 'getCancellationPolicy',
        'listing_ids' => 'getListingIds',
        'active' => 'getActive',
        'property_id' => 'getPropertyId',
        'pricing_type' => 'getPricingType',
        'max_occupancy' => 'getMaxOccupancy',
        'confirm' => 'getConfirm',
        'occupancy_rules' => 'getOccupancyRules',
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

    public const MEAL_PLAN_NONE = 'none';
    public const MEAL_PLAN_BREAKFAST = 'breakfast';
    public const MEAL_PLAN_HALF_BOARD = 'half_board';
    public const MEAL_PLAN_FULL_BOARD = 'full_board';
    public const MEAL_PLAN_ALL_INCLUSIVE = 'all_inclusive';
    public const MEAL_PLAN_LUNCH = 'lunch';
    public const MEAL_PLAN_DINNER = 'dinner';
    public const MEAL_PLAN_BREAKFAST_AND_LUNCH = 'breakfast_and_lunch';
    public const MEAL_PLAN_LUNCH_AND_DINNER = 'lunch_and_dinner';
    public const CANCELLATION_POLICY_FREE_CANCELLATION = 'free_cancellation';
    public const CANCELLATION_POLICY_FLEXIBLE = 'flexible';
    public const CANCELLATION_POLICY_MODERATE = 'moderate';
    public const CANCELLATION_POLICY_STRICT = 'strict';
    public const CANCELLATION_POLICY_SUPER_STRICT_30 = 'super_strict_30';
    public const CANCELLATION_POLICY_SUPER_STRICT_60 = 'super_strict_60';
    public const CANCELLATION_POLICY_NON_REFUNDABLE = 'non_refundable';
    public const PRICING_TYPE_STANDARD = 'standard';
    public const PRICING_TYPE_RLO = 'rlo';
    public const PRICING_TYPE_OBP = 'obp';
    public const PRICING_TYPE_LOS = 'los';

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
    public static function getCancellationPolicyAllowableValues()
    {
        return [
            self::CANCELLATION_POLICY_FREE_CANCELLATION,
            self::CANCELLATION_POLICY_FLEXIBLE,
            self::CANCELLATION_POLICY_MODERATE,
            self::CANCELLATION_POLICY_STRICT,
            self::CANCELLATION_POLICY_SUPER_STRICT_30,
            self::CANCELLATION_POLICY_SUPER_STRICT_60,
            self::CANCELLATION_POLICY_NON_REFUNDABLE,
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
        $this->setIfExists('name', $data ?? [], null);
        $this->setIfExists('derived', $data ?? [], null);
        $this->setIfExists('meal_plan', $data ?? [], null);
        $this->setIfExists('cancellation_policy', $data ?? [], null);
        $this->setIfExists('listing_ids', $data ?? [], null);
        $this->setIfExists('active', $data ?? [], null);
        $this->setIfExists('property_id', $data ?? [], null);
        $this->setIfExists('pricing_type', $data ?? [], null);
        $this->setIfExists('max_occupancy', $data ?? [], null);
        $this->setIfExists('confirm', $data ?? [], null);
        $this->setIfExists('occupancy_rules', $data ?? [], null);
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

        if (!is_null($this->container['name']) && (mb_strlen($this->container['name']) > 100)) {
            $invalidProperties[] = "invalid value for 'name', the character length must be smaller than or equal to 100.";
        }

        $allowedValues = self::getMealPlanAllowableValues();
        if (!is_null($this->container['meal_plan']) && !in_array($this->container['meal_plan'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'meal_plan', must be one of '%s'",
                $this->container['meal_plan'],
                implode("', '", $allowedValues)
            );
        }

        $allowedValues = self::getCancellationPolicyAllowableValues();
        if (!is_null($this->container['cancellation_policy']) && !in_array($this->container['cancellation_policy'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'cancellation_policy', must be one of '%s'",
                $this->container['cancellation_policy'],
                implode("', '", $allowedValues)
            );
        }

        if (!is_null($this->container['listing_ids']) && (count($this->container['listing_ids']) > 100)) {
            $invalidProperties[] = "invalid value for 'listing_ids', number of items must be less than or equal to 100.";
        }

        if (!is_null($this->container['listing_ids']) && (count($this->container['listing_ids']) < 1)) {
            $invalidProperties[] = "invalid value for 'listing_ids', number of items must be greater than or equal to 1.";
        }

        $allowedValues = self::getPricingTypeAllowableValues();
        if (!is_null($this->container['pricing_type']) && !in_array($this->container['pricing_type'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'pricing_type', must be one of '%s'",
                $this->container['pricing_type'],
                implode("', '", $allowedValues)
            );
        }

        if (!is_null($this->container['max_occupancy']) && ($this->container['max_occupancy'] < 1)) {
            $invalidProperties[] = "invalid value for 'max_occupancy', must be bigger than or equal to 1.";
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
            throw new InvalidArgumentException('non-nullable name cannot be null');
        }
        if ((mb_strlen($name) > 100)) {
            throw new InvalidArgumentException('invalid length for $name when calling RatePlanUpdateRequest., must be smaller than or equal to 100.');
        }

        $this->container['name'] = $name;

        return $this;
    }

    /**
     * Gets derived
     *
     * @return \Repull\Model\RatePlanUpdateRequestDerived|null
     */
    public function getDerived(): ?\Repull\Model\RatePlanUpdateRequestDerived
    {
        return $this->container['derived'];
    }

    /**
     * Sets derived
     *
     * @param \Repull\Model\RatePlanUpdateRequestDerived|null $derived derived
     *
     * @return $this
     */
    public function setDerived(?\Repull\Model\RatePlanUpdateRequestDerived $derived): static
    {
        if (is_null($derived)) {
            throw new InvalidArgumentException('non-nullable derived cannot be null');
        }
        $this->container['derived'] = $derived;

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
            throw new InvalidArgumentException('non-nullable meal_plan cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['meal_plan'] = $meal_plan;

        return $this;
    }

    /**
     * Gets cancellation_policy
     *
     * @return string|null
     */
    public function getCancellationPolicy(): ?string
    {
        return $this->container['cancellation_policy'];
    }

    /**
     * Sets cancellation_policy
     *
     * @param string|null $cancellation_policy cancellation_policy
     *
     * @return $this
     */
    public function setCancellationPolicy(?string $cancellation_policy): static
    {
        if (is_null($cancellation_policy)) {
            throw new InvalidArgumentException('non-nullable cancellation_policy cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['cancellation_policy'] = $cancellation_policy;

        return $this;
    }

    /**
     * Gets listing_ids
     *
     * @return int[]|null
     */
    public function getListingIds(): ?array
    {
        return $this->container['listing_ids'];
    }

    /**
     * Sets listing_ids
     *
     * @param int[]|null $listing_ids The full set of listings to sell the plan on.
     *
     * @return $this
     */
    public function setListingIds(?array $listing_ids): static
    {
        if (is_null($listing_ids)) {
            throw new InvalidArgumentException('non-nullable listing_ids cannot be null');
        }

        if ((count($listing_ids) > 100)) {
            throw new InvalidArgumentException('invalid value for $listing_ids when calling RatePlanUpdateRequest., number of items must be less than or equal to 100.');
        }
        if ((count($listing_ids) < 1)) {
            throw new InvalidArgumentException('invalid length for $listing_ids when calling RatePlanUpdateRequest., number of items must be greater than or equal to 1.');
        }
        $this->container['listing_ids'] = $listing_ids;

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
     * @param bool|null $active `false` deactivates, `true` reactivates.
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
     * @param string|null $pricing_type Booking.com: switch every room-rate of the plan to this pricing type. **Booking.com removes the existing prices of each room-rate that changes type** — send `confirm: true`, then send the prices again. `obp` and `los` work only where Booking.com has enabled them for the property.
     *
     * @return $this
     */
    public function setPricingType(?string $pricing_type): static
    {
        if (is_null($pricing_type)) {
            throw new InvalidArgumentException('non-nullable pricing_type cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['pricing_type'] = $pricing_type;

        return $this;
    }

    /**
     * Gets max_occupancy
     *
     * @return int|null
     */
    public function getMaxOccupancy(): ?int
    {
        return $this->container['max_occupancy'];
    }

    /**
     * Sets max_occupancy
     *
     * @param int|null $max_occupancy With `pricingType: \"rlo\"` only: the occupancy the single price is for (at most the room's max adults). Default: the room's max adults.
     *
     * @return $this
     */
    public function setMaxOccupancy(?int $max_occupancy): static
    {
        if (is_null($max_occupancy)) {
            throw new InvalidArgumentException('non-nullable max_occupancy cannot be null');
        }

        if (($max_occupancy < 1)) {
            throw new InvalidArgumentException('invalid value for $max_occupancy when calling RatePlanUpdateRequest., must be bigger than or equal to 1.');
        }

        $this->container['max_occupancy'] = $max_occupancy;

        return $this;
    }

    /**
     * Gets confirm
     *
     * @return bool|null
     */
    public function getConfirm(): ?bool
    {
        return $this->container['confirm'];
    }

    /**
     * Sets confirm
     *
     * @param bool|null $confirm Required as `true` with a `pricingType` that changes a room-rate: you accept that Booking.com removes its prices. Without it the request is refused with `422 confirmation_required` and nothing is sent. Expedia: required as `true` with a derived plan's new `adjustPercent` while other plans of the same kind on the room type use the old one (Partner Central moves them all).
     *
     * @return $this
     */
    public function setConfirm(?bool $confirm): static
    {
        if (is_null($confirm)) {
            throw new InvalidArgumentException('non-nullable confirm cannot be null');
        }
        $this->container['confirm'] = $confirm;

        return $this;
    }

    /**
     * Gets occupancy_rules
     *
     * @return \Repull\Model\RatePlanUpdateRequestOccupancyRules|null
     */
    public function getOccupancyRules(): ?\Repull\Model\RatePlanUpdateRequestOccupancyRules
    {
        return $this->container['occupancy_rules'];
    }

    /**
     * Sets occupancy_rules
     *
     * @param \Repull\Model\RatePlanUpdateRequestOccupancyRules|null $occupancy_rules occupancy_rules
     *
     * @return $this
     */
    public function setOccupancyRules(?\Repull\Model\RatePlanUpdateRequestOccupancyRules $occupancy_rules): static
    {
        if (is_null($occupancy_rules)) {
            throw new InvalidArgumentException('non-nullable occupancy_rules cannot be null');
        }
        $this->container['occupancy_rules'] = $occupancy_rules;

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
     * @param bool|null $verify With `occupancyRules`: read the rules back off Booking.com.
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


