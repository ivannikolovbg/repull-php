<?php
/**
 * CreateExpediaListingRatePlanRequest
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
 * CreateExpediaListingRatePlanRequest Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class CreateExpediaListingRatePlanRequest implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'createExpediaListingRatePlan_request';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'name' => 'string',
        'base_rate' => 'float',
        'occupants' => 'int',
        'cancel_policy_id' => 'string',
        'min_stay' => 'int',
        'max_stay' => 'int',
        'advance_booking' => '\Repull\Model\CreateExpediaListingRatePlanRequestAdvanceBooking',
        'members_only' => 'bool',
        'mobile_only' => 'bool',
        'breakfast' => 'bool',
        'value_adds' => 'string[]',
        'package_discount' => 'float'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'name' => null,
        'base_rate' => null,
        'occupants' => null,
        'cancel_policy_id' => null,
        'min_stay' => null,
        'max_stay' => null,
        'advance_booking' => null,
        'members_only' => null,
        'mobile_only' => null,
        'breakfast' => null,
        'value_adds' => null,
        'package_discount' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'name' => false,
        'base_rate' => false,
        'occupants' => false,
        'cancel_policy_id' => false,
        'min_stay' => true,
        'max_stay' => true,
        'advance_booking' => true,
        'members_only' => false,
        'mobile_only' => false,
        'breakfast' => false,
        'value_adds' => false,
        'package_discount' => false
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
        'base_rate' => 'baseRate',
        'occupants' => 'occupants',
        'cancel_policy_id' => 'cancelPolicyId',
        'min_stay' => 'minStay',
        'max_stay' => 'maxStay',
        'advance_booking' => 'advanceBooking',
        'members_only' => 'membersOnly',
        'mobile_only' => 'mobileOnly',
        'breakfast' => 'breakfast',
        'value_adds' => 'valueAdds',
        'package_discount' => 'packageDiscount'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'name' => 'setName',
        'base_rate' => 'setBaseRate',
        'occupants' => 'setOccupants',
        'cancel_policy_id' => 'setCancelPolicyId',
        'min_stay' => 'setMinStay',
        'max_stay' => 'setMaxStay',
        'advance_booking' => 'setAdvanceBooking',
        'members_only' => 'setMembersOnly',
        'mobile_only' => 'setMobileOnly',
        'breakfast' => 'setBreakfast',
        'value_adds' => 'setValueAdds',
        'package_discount' => 'setPackageDiscount'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'name' => 'getName',
        'base_rate' => 'getBaseRate',
        'occupants' => 'getOccupants',
        'cancel_policy_id' => 'getCancelPolicyId',
        'min_stay' => 'getMinStay',
        'max_stay' => 'getMaxStay',
        'advance_booking' => 'getAdvanceBooking',
        'members_only' => 'getMembersOnly',
        'mobile_only' => 'getMobileOnly',
        'breakfast' => 'getBreakfast',
        'value_adds' => 'getValueAdds',
        'package_discount' => 'getPackageDiscount'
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
        $this->setIfExists('base_rate', $data ?? [], null);
        $this->setIfExists('occupants', $data ?? [], null);
        $this->setIfExists('cancel_policy_id', $data ?? [], null);
        $this->setIfExists('min_stay', $data ?? [], null);
        $this->setIfExists('max_stay', $data ?? [], null);
        $this->setIfExists('advance_booking', $data ?? [], null);
        $this->setIfExists('members_only', $data ?? [], null);
        $this->setIfExists('mobile_only', $data ?? [], null);
        $this->setIfExists('breakfast', $data ?? [], null);
        $this->setIfExists('value_adds', $data ?? [], null);
        $this->setIfExists('package_discount', $data ?? [], null);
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

        if ($this->container['name'] === null) {
            $invalidProperties[] = "'name' can't be null";
        }
        if ($this->container['base_rate'] === null) {
            $invalidProperties[] = "'base_rate' can't be null";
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
     * @return string
     */
    public function getName(): string
    {
        return $this->container['name'];
    }

    /**
     * Sets name
     *
     * @param string $name name
     *
     * @return $this
     */
    public function setName(string $name): static
    {
        if (is_null($name)) {
            throw new InvalidArgumentException('non-nullable name cannot be null');
        }
        $this->container['name'] = $name;

        return $this;
    }

    /**
     * Gets base_rate
     *
     * @return float
     */
    public function getBaseRate(): float
    {
        return $this->container['base_rate'];
    }

    /**
     * Sets base_rate
     *
     * @param float $base_rate base_rate
     *
     * @return $this
     */
    public function setBaseRate(float $base_rate): static
    {
        if (is_null($base_rate)) {
            throw new InvalidArgumentException('non-nullable base_rate cannot be null');
        }
        $this->container['base_rate'] = $base_rate;

        return $this;
    }

    /**
     * Gets occupants
     *
     * @return int|null
     */
    public function getOccupants(): ?int
    {
        return $this->container['occupants'];
    }

    /**
     * Sets occupants
     *
     * @param int|null $occupants occupants
     *
     * @return $this
     */
    public function setOccupants(?int $occupants): static
    {
        if (is_null($occupants)) {
            throw new InvalidArgumentException('non-nullable occupants cannot be null');
        }
        $this->container['occupants'] = $occupants;

        return $this;
    }

    /**
     * Gets cancel_policy_id
     *
     * @return string|null
     */
    public function getCancelPolicyId(): ?string
    {
        return $this->container['cancel_policy_id'];
    }

    /**
     * Sets cancel_policy_id
     *
     * @param string|null $cancel_policy_id cancel_policy_id
     *
     * @return $this
     */
    public function setCancelPolicyId(?string $cancel_policy_id): static
    {
        if (is_null($cancel_policy_id)) {
            throw new InvalidArgumentException('non-nullable cancel_policy_id cannot be null');
        }
        $this->container['cancel_policy_id'] = $cancel_policy_id;

        return $this;
    }

    /**
     * Gets min_stay
     *
     * @return int|null
     */
    public function getMinStay(): ?int
    {
        return $this->container['min_stay'];
    }

    /**
     * Sets min_stay
     *
     * @param int|null $min_stay min_stay
     *
     * @return $this
     */
    public function setMinStay(?int $min_stay): static
    {
        if (is_null($min_stay)) {
            array_push($this->openAPINullablesSetToNull, 'min_stay');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('min_stay', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['min_stay'] = $min_stay;

        return $this;
    }

    /**
     * Gets max_stay
     *
     * @return int|null
     */
    public function getMaxStay(): ?int
    {
        return $this->container['max_stay'];
    }

    /**
     * Sets max_stay
     *
     * @param int|null $max_stay max_stay
     *
     * @return $this
     */
    public function setMaxStay(?int $max_stay): static
    {
        if (is_null($max_stay)) {
            array_push($this->openAPINullablesSetToNull, 'max_stay');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('max_stay', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['max_stay'] = $max_stay;

        return $this;
    }

    /**
     * Gets advance_booking
     *
     * @return \Repull\Model\CreateExpediaListingRatePlanRequestAdvanceBooking|null
     */
    public function getAdvanceBooking(): ?\Repull\Model\CreateExpediaListingRatePlanRequestAdvanceBooking
    {
        return $this->container['advance_booking'];
    }

    /**
     * Sets advance_booking
     *
     * @param \Repull\Model\CreateExpediaListingRatePlanRequestAdvanceBooking|null $advance_booking advance_booking
     *
     * @return $this
     */
    public function setAdvanceBooking(?\Repull\Model\CreateExpediaListingRatePlanRequestAdvanceBooking $advance_booking): static
    {
        if (is_null($advance_booking)) {
            array_push($this->openAPINullablesSetToNull, 'advance_booking');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('advance_booking', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['advance_booking'] = $advance_booking;

        return $this;
    }

    /**
     * Gets members_only
     *
     * @return bool|null
     */
    public function getMembersOnly(): ?bool
    {
        return $this->container['members_only'];
    }

    /**
     * Sets members_only
     *
     * @param bool|null $members_only members_only
     *
     * @return $this
     */
    public function setMembersOnly(?bool $members_only): static
    {
        if (is_null($members_only)) {
            throw new InvalidArgumentException('non-nullable members_only cannot be null');
        }
        $this->container['members_only'] = $members_only;

        return $this;
    }

    /**
     * Gets mobile_only
     *
     * @return bool|null
     */
    public function getMobileOnly(): ?bool
    {
        return $this->container['mobile_only'];
    }

    /**
     * Sets mobile_only
     *
     * @param bool|null $mobile_only mobile_only
     *
     * @return $this
     */
    public function setMobileOnly(?bool $mobile_only): static
    {
        if (is_null($mobile_only)) {
            throw new InvalidArgumentException('non-nullable mobile_only cannot be null');
        }
        $this->container['mobile_only'] = $mobile_only;

        return $this;
    }

    /**
     * Gets breakfast
     *
     * @return bool|null
     */
    public function getBreakfast(): ?bool
    {
        return $this->container['breakfast'];
    }

    /**
     * Sets breakfast
     *
     * @param bool|null $breakfast breakfast
     *
     * @return $this
     */
    public function setBreakfast(?bool $breakfast): static
    {
        if (is_null($breakfast)) {
            throw new InvalidArgumentException('non-nullable breakfast cannot be null');
        }
        $this->container['breakfast'] = $breakfast;

        return $this;
    }

    /**
     * Gets value_adds
     *
     * @return string[]|null
     */
    public function getValueAdds(): ?array
    {
        return $this->container['value_adds'];
    }

    /**
     * Sets value_adds
     *
     * @param string[]|null $value_adds value_adds
     *
     * @return $this
     */
    public function setValueAdds(?array $value_adds): static
    {
        if (is_null($value_adds)) {
            throw new InvalidArgumentException('non-nullable value_adds cannot be null');
        }
        $this->container['value_adds'] = $value_adds;

        return $this;
    }

    /**
     * Gets package_discount
     *
     * @return float|null
     */
    public function getPackageDiscount(): ?float
    {
        return $this->container['package_discount'];
    }

    /**
     * Sets package_discount
     *
     * @param float|null $package_discount package_discount
     *
     * @return $this
     */
    public function setPackageDiscount(?float $package_discount): static
    {
        if (is_null($package_discount)) {
            throw new InvalidArgumentException('non-nullable package_discount cannot be null');
        }
        $this->container['package_discount'] = $package_discount;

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


