<?php
/**
 * GetAirbnbProperty200ResponseAttributesCancellation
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
 * GetAirbnbProperty200ResponseAttributesCancellation Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class GetAirbnbProperty200ResponseAttributesCancellation implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'get_airbnb_property_200_response_attributes_cancellation';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'short_stay_policy' => 'string',
        'short_stay_policy_id' => 'string',
        'long_stay_policy' => 'string',
        'non_refundable' => '\Repull\Model\GetAirbnbProperty200ResponseAttributesCancellationNonRefundable',
        'eligible_short_stay_policies' => 'string[]',
        'eligible_long_stay_policies' => 'string[]'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'short_stay_policy' => null,
        'short_stay_policy_id' => null,
        'long_stay_policy' => null,
        'non_refundable' => null,
        'eligible_short_stay_policies' => null,
        'eligible_long_stay_policies' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'short_stay_policy' => true,
        'short_stay_policy_id' => true,
        'long_stay_policy' => true,
        'non_refundable' => false,
        'eligible_short_stay_policies' => false,
        'eligible_long_stay_policies' => false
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
        'short_stay_policy' => 'shortStayPolicy',
        'short_stay_policy_id' => 'shortStayPolicyId',
        'long_stay_policy' => 'longStayPolicy',
        'non_refundable' => 'nonRefundable',
        'eligible_short_stay_policies' => 'eligibleShortStayPolicies',
        'eligible_long_stay_policies' => 'eligibleLongStayPolicies'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'short_stay_policy' => 'setShortStayPolicy',
        'short_stay_policy_id' => 'setShortStayPolicyId',
        'long_stay_policy' => 'setLongStayPolicy',
        'non_refundable' => 'setNonRefundable',
        'eligible_short_stay_policies' => 'setEligibleShortStayPolicies',
        'eligible_long_stay_policies' => 'setEligibleLongStayPolicies'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'short_stay_policy' => 'getShortStayPolicy',
        'short_stay_policy_id' => 'getShortStayPolicyId',
        'long_stay_policy' => 'getLongStayPolicy',
        'non_refundable' => 'getNonRefundable',
        'eligible_short_stay_policies' => 'getEligibleShortStayPolicies',
        'eligible_long_stay_policies' => 'getEligibleLongStayPolicies'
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

    public const SHORT_STAY_POLICY_FLEXIBLE = 'flexible';
    public const SHORT_STAY_POLICY_MODERATE = 'moderate';
    public const SHORT_STAY_POLICY_LIMITED = 'limited';
    public const SHORT_STAY_POLICY_FIRM = 'firm';
    public const SHORT_STAY_POLICY_STRICT = 'strict';
    public const SHORT_STAY_POLICY_SUPER_STRICT = 'super_strict';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getShortStayPolicyAllowableValues()
    {
        return [
            self::SHORT_STAY_POLICY_FLEXIBLE,
            self::SHORT_STAY_POLICY_MODERATE,
            self::SHORT_STAY_POLICY_LIMITED,
            self::SHORT_STAY_POLICY_FIRM,
            self::SHORT_STAY_POLICY_STRICT,
            self::SHORT_STAY_POLICY_SUPER_STRICT,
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
        $this->setIfExists('short_stay_policy', $data ?? [], null);
        $this->setIfExists('short_stay_policy_id', $data ?? [], null);
        $this->setIfExists('long_stay_policy', $data ?? [], null);
        $this->setIfExists('non_refundable', $data ?? [], null);
        $this->setIfExists('eligible_short_stay_policies', $data ?? [], null);
        $this->setIfExists('eligible_long_stay_policies', $data ?? [], null);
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

        $allowedValues = self::getShortStayPolicyAllowableValues();
        if (!is_null($this->container['short_stay_policy']) && !in_array($this->container['short_stay_policy'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'short_stay_policy', must be one of '%s'",
                $this->container['short_stay_policy'],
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
     * Gets short_stay_policy
     *
     * @return string|null
     */
    public function getShortStayPolicy(): ?string
    {
        return $this->container['short_stay_policy'];
    }

    /**
     * Sets short_stay_policy
     *
     * @param string|null $short_stay_policy `limited` is CANCEL_FIRM_14 (Airbnb's Limited), `firm` CANCEL_BETTER_STRICT_WITH_GRACE_PERIOD (Airbnb's Firm).
     *
     * @return $this
     */
    public function setShortStayPolicy(?string $short_stay_policy): static
    {
        if (is_null($short_stay_policy)) {
            array_push($this->openAPINullablesSetToNull, 'short_stay_policy');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('short_stay_policy', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['short_stay_policy'] = $short_stay_policy;

        return $this;
    }

    /**
     * Gets short_stay_policy_id
     *
     * @return string|null
     */
    public function getShortStayPolicyId(): ?string
    {
        return $this->container['short_stay_policy_id'];
    }

    /**
     * Sets short_stay_policy_id
     *
     * @param string|null $short_stay_policy_id Airbnb's own id, e.g. `CANCEL_FIRM_14` (Limited).
     *
     * @return $this
     */
    public function setShortStayPolicyId(?string $short_stay_policy_id): static
    {
        if (is_null($short_stay_policy_id)) {
            array_push($this->openAPINullablesSetToNull, 'short_stay_policy_id');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('short_stay_policy_id', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['short_stay_policy_id'] = $short_stay_policy_id;

        return $this;
    }

    /**
     * Gets long_stay_policy
     *
     * @return string|null
     */
    public function getLongStayPolicy(): ?string
    {
        return $this->container['long_stay_policy'];
    }

    /**
     * Sets long_stay_policy
     *
     * @param string|null $long_stay_policy long_stay_policy
     *
     * @return $this
     */
    public function setLongStayPolicy(?string $long_stay_policy): static
    {
        if (is_null($long_stay_policy)) {
            array_push($this->openAPINullablesSetToNull, 'long_stay_policy');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('long_stay_policy', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['long_stay_policy'] = $long_stay_policy;

        return $this;
    }

    /**
     * Gets non_refundable
     *
     * @return \Repull\Model\GetAirbnbProperty200ResponseAttributesCancellationNonRefundable|null
     */
    public function getNonRefundable(): ?\Repull\Model\GetAirbnbProperty200ResponseAttributesCancellationNonRefundable
    {
        return $this->container['non_refundable'];
    }

    /**
     * Sets non_refundable
     *
     * @param \Repull\Model\GetAirbnbProperty200ResponseAttributesCancellationNonRefundable|null $non_refundable non_refundable
     *
     * @return $this
     */
    public function setNonRefundable(?\Repull\Model\GetAirbnbProperty200ResponseAttributesCancellationNonRefundable $non_refundable): static
    {
        if (is_null($non_refundable)) {
            throw new InvalidArgumentException('non-nullable non_refundable cannot be null');
        }
        $this->container['non_refundable'] = $non_refundable;

        return $this;
    }

    /**
     * Gets eligible_short_stay_policies
     *
     * @return string[]|null
     */
    public function getEligibleShortStayPolicies(): ?array
    {
        return $this->container['eligible_short_stay_policies'];
    }

    /**
     * Sets eligible_short_stay_policies
     *
     * @param string[]|null $eligible_short_stay_policies The short-stay policies this property may use.
     *
     * @return $this
     */
    public function setEligibleShortStayPolicies(?array $eligible_short_stay_policies): static
    {
        if (is_null($eligible_short_stay_policies)) {
            throw new InvalidArgumentException('non-nullable eligible_short_stay_policies cannot be null');
        }
        $this->container['eligible_short_stay_policies'] = $eligible_short_stay_policies;

        return $this;
    }

    /**
     * Gets eligible_long_stay_policies
     *
     * @return string[]|null
     */
    public function getEligibleLongStayPolicies(): ?array
    {
        return $this->container['eligible_long_stay_policies'];
    }

    /**
     * Sets eligible_long_stay_policies
     *
     * @param string[]|null $eligible_long_stay_policies eligible_long_stay_policies
     *
     * @return $this
     */
    public function setEligibleLongStayPolicies(?array $eligible_long_stay_policies): static
    {
        if (is_null($eligible_long_stay_policies)) {
            throw new InvalidArgumentException('non-nullable eligible_long_stay_policies cannot be null');
        }
        $this->container['eligible_long_stay_policies'] = $eligible_long_stay_policies;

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


