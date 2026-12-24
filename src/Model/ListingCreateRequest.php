<?php
/**
 * ListingCreateRequest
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
 * ListingCreateRequest Class Doc Comment
 *
 * @description Inputs for &#x60;POST /v1/listings&#x60;.  **Address requirements — read this before you build the payload.** Publishing to Airbnb runs a create preflight that refuses the listing outright if the address is incomplete, and the refusal only surfaces later, at publish time. Airbnb requires &#x60;street&#x60; and &#x60;city&#x60; for every country. For a **US** property it additionally requires &#x60;state&#x60; and &#x60;postalCode&#x60;. Crucially, **omitting &#x60;countryCode&#x60; makes the listing behave as US**, so a listing created without a country needs &#x60;state&#x60; and &#x60;postalCode&#x60; too. Send &#x60;countryCode&#x60; explicitly for a non-US property. &#x60;lat&#x60;/&#x60;lng&#x60; alone are not enough — Airbnb rejects coordinates that are not backed by a full postal address. Use &#x60;GET /v1/listings/{id}/publish-status&#x60; to see which parts are still missing before you attempt a publish.
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class ListingCreateRequest implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'ListingCreateRequest';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'name' => 'string',
        'property_type' => 'string',
        'room_type_category' => 'string',
        'property_type_category' => 'string',
        'street' => 'string',
        'city' => 'string',
        'state' => 'string',
        'postal_code' => 'string',
        'zipcode' => 'string',
        'country_code' => 'string',
        'lat' => 'float',
        'lng' => 'float',
        'bedrooms' => 'int',
        'bathrooms' => 'float',
        'beds' => 'int',
        'person_capacity' => 'int',
        'summary' => 'string',
        'description' => 'string',
        'default_daily_price' => 'float',
        'weekend_price' => 'float',
        'price_per_extra_guest' => 'float',
        'cleaning_fee' => 'float',
        'cancellation_policy' => 'string',
        'check_in_time_start' => 'string',
        'check_out_time' => 'string',
        'allows_pets' => 'bool',
        'allows_smoking' => 'bool',
        'allows_children' => 'bool',
        'allows_events' => 'bool'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'name' => null,
        'property_type' => null,
        'room_type_category' => null,
        'property_type_category' => null,
        'street' => null,
        'city' => null,
        'state' => null,
        'postal_code' => null,
        'zipcode' => null,
        'country_code' => null,
        'lat' => null,
        'lng' => null,
        'bedrooms' => null,
        'bathrooms' => null,
        'beds' => null,
        'person_capacity' => null,
        'summary' => null,
        'description' => null,
        'default_daily_price' => null,
        'weekend_price' => null,
        'price_per_extra_guest' => null,
        'cleaning_fee' => null,
        'cancellation_policy' => null,
        'check_in_time_start' => null,
        'check_out_time' => null,
        'allows_pets' => null,
        'allows_smoking' => null,
        'allows_children' => null,
        'allows_events' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'name' => false,
        'property_type' => false,
        'room_type_category' => false,
        'property_type_category' => false,
        'street' => false,
        'city' => false,
        'state' => false,
        'postal_code' => false,
        'zipcode' => false,
        'country_code' => false,
        'lat' => false,
        'lng' => false,
        'bedrooms' => false,
        'bathrooms' => false,
        'beds' => false,
        'person_capacity' => false,
        'summary' => false,
        'description' => false,
        'default_daily_price' => false,
        'weekend_price' => true,
        'price_per_extra_guest' => true,
        'cleaning_fee' => false,
        'cancellation_policy' => false,
        'check_in_time_start' => false,
        'check_out_time' => false,
        'allows_pets' => false,
        'allows_smoking' => false,
        'allows_children' => false,
        'allows_events' => false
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
        'property_type' => 'propertyType',
        'room_type_category' => 'roomTypeCategory',
        'property_type_category' => 'propertyTypeCategory',
        'street' => 'street',
        'city' => 'city',
        'state' => 'state',
        'postal_code' => 'postalCode',
        'zipcode' => 'zipcode',
        'country_code' => 'countryCode',
        'lat' => 'lat',
        'lng' => 'lng',
        'bedrooms' => 'bedrooms',
        'bathrooms' => 'bathrooms',
        'beds' => 'beds',
        'person_capacity' => 'personCapacity',
        'summary' => 'summary',
        'description' => 'description',
        'default_daily_price' => 'defaultDailyPrice',
        'weekend_price' => 'weekendPrice',
        'price_per_extra_guest' => 'pricePerExtraGuest',
        'cleaning_fee' => 'cleaningFee',
        'cancellation_policy' => 'cancellationPolicy',
        'check_in_time_start' => 'checkInTimeStart',
        'check_out_time' => 'checkOutTime',
        'allows_pets' => 'allowsPets',
        'allows_smoking' => 'allowsSmoking',
        'allows_children' => 'allowsChildren',
        'allows_events' => 'allowsEvents'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'name' => 'setName',
        'property_type' => 'setPropertyType',
        'room_type_category' => 'setRoomTypeCategory',
        'property_type_category' => 'setPropertyTypeCategory',
        'street' => 'setStreet',
        'city' => 'setCity',
        'state' => 'setState',
        'postal_code' => 'setPostalCode',
        'zipcode' => 'setZipcode',
        'country_code' => 'setCountryCode',
        'lat' => 'setLat',
        'lng' => 'setLng',
        'bedrooms' => 'setBedrooms',
        'bathrooms' => 'setBathrooms',
        'beds' => 'setBeds',
        'person_capacity' => 'setPersonCapacity',
        'summary' => 'setSummary',
        'description' => 'setDescription',
        'default_daily_price' => 'setDefaultDailyPrice',
        'weekend_price' => 'setWeekendPrice',
        'price_per_extra_guest' => 'setPricePerExtraGuest',
        'cleaning_fee' => 'setCleaningFee',
        'cancellation_policy' => 'setCancellationPolicy',
        'check_in_time_start' => 'setCheckInTimeStart',
        'check_out_time' => 'setCheckOutTime',
        'allows_pets' => 'setAllowsPets',
        'allows_smoking' => 'setAllowsSmoking',
        'allows_children' => 'setAllowsChildren',
        'allows_events' => 'setAllowsEvents'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'name' => 'getName',
        'property_type' => 'getPropertyType',
        'room_type_category' => 'getRoomTypeCategory',
        'property_type_category' => 'getPropertyTypeCategory',
        'street' => 'getStreet',
        'city' => 'getCity',
        'state' => 'getState',
        'postal_code' => 'getPostalCode',
        'zipcode' => 'getZipcode',
        'country_code' => 'getCountryCode',
        'lat' => 'getLat',
        'lng' => 'getLng',
        'bedrooms' => 'getBedrooms',
        'bathrooms' => 'getBathrooms',
        'beds' => 'getBeds',
        'person_capacity' => 'getPersonCapacity',
        'summary' => 'getSummary',
        'description' => 'getDescription',
        'default_daily_price' => 'getDefaultDailyPrice',
        'weekend_price' => 'getWeekendPrice',
        'price_per_extra_guest' => 'getPricePerExtraGuest',
        'cleaning_fee' => 'getCleaningFee',
        'cancellation_policy' => 'getCancellationPolicy',
        'check_in_time_start' => 'getCheckInTimeStart',
        'check_out_time' => 'getCheckOutTime',
        'allows_pets' => 'getAllowsPets',
        'allows_smoking' => 'getAllowsSmoking',
        'allows_children' => 'getAllowsChildren',
        'allows_events' => 'getAllowsEvents'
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

    public const ROOM_TYPE_CATEGORY_ENTIRE_HOME = 'entire_home';
    public const ROOM_TYPE_CATEGORY_PRIVATE_ROOM = 'private_room';
    public const ROOM_TYPE_CATEGORY_SHARED_ROOM = 'shared_room';
    public const ROOM_TYPE_CATEGORY_HOTEL_ROOM = 'hotel_room';
    public const CANCELLATION_POLICY_FLEXIBLE = 'flexible';
    public const CANCELLATION_POLICY_MODERATE = 'moderate';
    public const CANCELLATION_POLICY_STRICT = 'strict';
    public const CANCELLATION_POLICY_SUPER_STRICT = 'super_strict';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getRoomTypeCategoryAllowableValues()
    {
        return [
            self::ROOM_TYPE_CATEGORY_ENTIRE_HOME,
            self::ROOM_TYPE_CATEGORY_PRIVATE_ROOM,
            self::ROOM_TYPE_CATEGORY_SHARED_ROOM,
            self::ROOM_TYPE_CATEGORY_HOTEL_ROOM,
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
            self::CANCELLATION_POLICY_FLEXIBLE,
            self::CANCELLATION_POLICY_MODERATE,
            self::CANCELLATION_POLICY_STRICT,
            self::CANCELLATION_POLICY_SUPER_STRICT,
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
        $this->setIfExists('property_type', $data ?? [], null);
        $this->setIfExists('room_type_category', $data ?? [], null);
        $this->setIfExists('property_type_category', $data ?? [], null);
        $this->setIfExists('street', $data ?? [], null);
        $this->setIfExists('city', $data ?? [], null);
        $this->setIfExists('state', $data ?? [], null);
        $this->setIfExists('postal_code', $data ?? [], null);
        $this->setIfExists('zipcode', $data ?? [], null);
        $this->setIfExists('country_code', $data ?? [], null);
        $this->setIfExists('lat', $data ?? [], null);
        $this->setIfExists('lng', $data ?? [], null);
        $this->setIfExists('bedrooms', $data ?? [], null);
        $this->setIfExists('bathrooms', $data ?? [], null);
        $this->setIfExists('beds', $data ?? [], null);
        $this->setIfExists('person_capacity', $data ?? [], null);
        $this->setIfExists('summary', $data ?? [], null);
        $this->setIfExists('description', $data ?? [], null);
        $this->setIfExists('default_daily_price', $data ?? [], null);
        $this->setIfExists('weekend_price', $data ?? [], null);
        $this->setIfExists('price_per_extra_guest', $data ?? [], null);
        $this->setIfExists('cleaning_fee', $data ?? [], null);
        $this->setIfExists('cancellation_policy', $data ?? [], null);
        $this->setIfExists('check_in_time_start', $data ?? [], null);
        $this->setIfExists('check_out_time', $data ?? [], null);
        $this->setIfExists('allows_pets', $data ?? [], null);
        $this->setIfExists('allows_smoking', $data ?? [], null);
        $this->setIfExists('allows_children', $data ?? [], null);
        $this->setIfExists('allows_events', $data ?? [], null);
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
        $allowedValues = self::getRoomTypeCategoryAllowableValues();
        if (!is_null($this->container['room_type_category']) && !in_array($this->container['room_type_category'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'room_type_category', must be one of '%s'",
                $this->container['room_type_category'],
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
     * @param string $name Public guest-facing title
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
     * Gets property_type
     *
     * @return string|null
     */
    public function getPropertyType(): ?string
    {
        return $this->container['property_type'];
    }

    /**
     * Sets property_type
     *
     * @param string|null $property_type property_type
     *
     * @return $this
     */
    public function setPropertyType(?string $property_type): static
    {
        if (is_null($property_type)) {
            throw new InvalidArgumentException('non-nullable property_type cannot be null');
        }
        $this->container['property_type'] = $property_type;

        return $this;
    }

    /**
     * Gets room_type_category
     *
     * @return string|null
     */
    public function getRoomTypeCategory(): ?string
    {
        return $this->container['room_type_category'];
    }

    /**
     * Sets room_type_category
     *
     * @param string|null $room_type_category What the guest actually gets. Airbnb refuses to activate a listing that has not stated one, answering \"Please specify a valid room type\" — which reads like a beds problem and is not. It is never defaulted: most listings are an entire home, but hundreds are a private or hotel room, and publishing one of those as an entire home is a false claim about someone's property. Settable later with `PUT /v1/listings/{id}/content` under `details`.
     *
     * @return $this
     */
    public function setRoomTypeCategory(?string $room_type_category): static
    {
        if (is_null($room_type_category)) {
            throw new InvalidArgumentException('non-nullable room_type_category cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['room_type_category'] = $room_type_category;

        return $this;
    }

    /**
     * Gets property_type_category
     *
     * @return string|null
     */
    public function getPropertyTypeCategory(): ?string
    {
        return $this->container['property_type_category'];
    }

    /**
     * Sets property_type_category
     *
     * @param string|null $property_type_category Airbnb's finer property-type category, when you know it. Optional.
     *
     * @return $this
     */
    public function setPropertyTypeCategory(?string $property_type_category): static
    {
        if (is_null($property_type_category)) {
            throw new InvalidArgumentException('non-nullable property_type_category cannot be null');
        }
        $this->container['property_type_category'] = $property_type_category;

        return $this;
    }

    /**
     * Gets street
     *
     * @return string|null
     */
    public function getStreet(): ?string
    {
        return $this->container['street'];
    }

    /**
     * Sets street
     *
     * @param string|null $street Street address including the number. Required by Airbnb for every country — a publish is refused without it.
     *
     * @return $this
     */
    public function setStreet(?string $street): static
    {
        if (is_null($street)) {
            throw new InvalidArgumentException('non-nullable street cannot be null');
        }
        $this->container['street'] = $street;

        return $this;
    }

    /**
     * Gets city
     *
     * @return string|null
     */
    public function getCity(): ?string
    {
        return $this->container['city'];
    }

    /**
     * Sets city
     *
     * @param string|null $city City / town. Required by Airbnb for every country — a publish is refused without it.
     *
     * @return $this
     */
    public function setCity(?string $city): static
    {
        if (is_null($city)) {
            throw new InvalidArgumentException('non-nullable city cannot be null');
        }
        $this->container['city'] = $city;

        return $this;
    }

    /**
     * Gets state
     *
     * @return string|null
     */
    public function getState(): ?string
    {
        return $this->container['state'];
    }

    /**
     * Sets state
     *
     * @param string|null $state State, province or region. **Required for a US property**, and a listing with no `countryCode` counts as US. Optional elsewhere, but stored and used wherever the channel carries it.
     *
     * @return $this
     */
    public function setState(?string $state): static
    {
        if (is_null($state)) {
            throw new InvalidArgumentException('non-nullable state cannot be null');
        }
        $this->container['state'] = $state;

        return $this;
    }

    /**
     * Gets postal_code
     *
     * @return string|null
     */
    public function getPostalCode(): ?string
    {
        return $this->container['postal_code'];
    }

    /**
     * Sets postal_code
     *
     * @param string|null $postal_code Postal code — ZIP in the US, postcode in the UK, and so on. **Required for a US property**, and a listing with no `countryCode` counts as US. Send the complete code: Booking.com rejects a partial postcode such as `SW6` where the full value is `SW6 1EP`. Alias: `zipcode`.
     *
     * @return $this
     */
    public function setPostalCode(?string $postal_code): static
    {
        if (is_null($postal_code)) {
            throw new InvalidArgumentException('non-nullable postal_code cannot be null');
        }
        $this->container['postal_code'] = $postal_code;

        return $this;
    }

    /**
     * Gets zipcode
     *
     * @return string|null
     */
    public function getZipcode(): ?string
    {
        return $this->container['zipcode'];
    }

    /**
     * Sets zipcode
     *
     * @param string|null $zipcode Alias for `postalCode`, accepted because it is the field name on the Airbnb mirror. `postalCode` wins if you send both. Prefer `postalCode` — the field holds non-US postcodes too.
     *
     * @return $this
     */
    public function setZipcode(?string $zipcode): static
    {
        if (is_null($zipcode)) {
            throw new InvalidArgumentException('non-nullable zipcode cannot be null');
        }
        $this->container['zipcode'] = $zipcode;

        return $this;
    }

    /**
     * Gets country_code
     *
     * @return string|null
     */
    public function getCountryCode(): ?string
    {
        return $this->container['country_code'];
    }

    /**
     * Sets country_code
     *
     * @param string|null $country_code ISO-3166 alpha-2 country code. **Send this for any non-US property.** Omitting it does not mean \"unknown\" — the publish path treats a listing with no country as US, which then requires `state` and `postalCode` and will refuse the listing when they are absent.
     *
     * @return $this
     */
    public function setCountryCode(?string $country_code): static
    {
        if (is_null($country_code)) {
            throw new InvalidArgumentException('non-nullable country_code cannot be null');
        }
        $this->container['country_code'] = $country_code;

        return $this;
    }

    /**
     * Gets lat
     *
     * @return float|null
     */
    public function getLat(): ?float
    {
        return $this->container['lat'];
    }

    /**
     * Sets lat
     *
     * @param float|null $lat Latitude. Useful for map search, but never a substitute for the postal address — Airbnb rejects coordinates it cannot reconcile with a full address.
     *
     * @return $this
     */
    public function setLat(?float $lat): static
    {
        if (is_null($lat)) {
            throw new InvalidArgumentException('non-nullable lat cannot be null');
        }
        $this->container['lat'] = $lat;

        return $this;
    }

    /**
     * Gets lng
     *
     * @return float|null
     */
    public function getLng(): ?float
    {
        return $this->container['lng'];
    }

    /**
     * Sets lng
     *
     * @param float|null $lng Longitude. See `lat`.
     *
     * @return $this
     */
    public function setLng(?float $lng): static
    {
        if (is_null($lng)) {
            throw new InvalidArgumentException('non-nullable lng cannot be null');
        }
        $this->container['lng'] = $lng;

        return $this;
    }

    /**
     * Gets bedrooms
     *
     * @return int|null
     */
    public function getBedrooms(): ?int
    {
        return $this->container['bedrooms'];
    }

    /**
     * Sets bedrooms
     *
     * @param int|null $bedrooms bedrooms
     *
     * @return $this
     */
    public function setBedrooms(?int $bedrooms): static
    {
        if (is_null($bedrooms)) {
            throw new InvalidArgumentException('non-nullable bedrooms cannot be null');
        }
        $this->container['bedrooms'] = $bedrooms;

        return $this;
    }

    /**
     * Gets bathrooms
     *
     * @return float|null
     */
    public function getBathrooms(): ?float
    {
        return $this->container['bathrooms'];
    }

    /**
     * Sets bathrooms
     *
     * @param float|null $bathrooms bathrooms
     *
     * @return $this
     */
    public function setBathrooms(?float $bathrooms): static
    {
        if (is_null($bathrooms)) {
            throw new InvalidArgumentException('non-nullable bathrooms cannot be null');
        }
        $this->container['bathrooms'] = $bathrooms;

        return $this;
    }

    /**
     * Gets beds
     *
     * @return int|null
     */
    public function getBeds(): ?int
    {
        return $this->container['beds'];
    }

    /**
     * Sets beds
     *
     * @param int|null $beds beds
     *
     * @return $this
     */
    public function setBeds(?int $beds): static
    {
        if (is_null($beds)) {
            throw new InvalidArgumentException('non-nullable beds cannot be null');
        }
        $this->container['beds'] = $beds;

        return $this;
    }

    /**
     * Gets person_capacity
     *
     * @return int|null
     */
    public function getPersonCapacity(): ?int
    {
        return $this->container['person_capacity'];
    }

    /**
     * Sets person_capacity
     *
     * @param int|null $person_capacity person_capacity
     *
     * @return $this
     */
    public function setPersonCapacity(?int $person_capacity): static
    {
        if (is_null($person_capacity)) {
            throw new InvalidArgumentException('non-nullable person_capacity cannot be null');
        }
        $this->container['person_capacity'] = $person_capacity;

        return $this;
    }

    /**
     * Gets summary
     *
     * @return string|null
     */
    public function getSummary(): ?string
    {
        return $this->container['summary'];
    }

    /**
     * Sets summary
     *
     * @param string|null $summary summary
     *
     * @return $this
     */
    public function setSummary(?string $summary): static
    {
        if (is_null($summary)) {
            throw new InvalidArgumentException('non-nullable summary cannot be null');
        }
        $this->container['summary'] = $summary;

        return $this;
    }

    /**
     * Gets description
     *
     * @return string|null
     */
    public function getDescription(): ?string
    {
        return $this->container['description'];
    }

    /**
     * Sets description
     *
     * @param string|null $description description
     *
     * @return $this
     */
    public function setDescription(?string $description): static
    {
        if (is_null($description)) {
            throw new InvalidArgumentException('non-nullable description cannot be null');
        }
        $this->container['description'] = $description;

        return $this;
    }

    /**
     * Gets default_daily_price
     *
     * @return float|null
     */
    public function getDefaultDailyPrice(): ?float
    {
        return $this->container['default_daily_price'];
    }

    /**
     * Sets default_daily_price
     *
     * @param float|null $default_daily_price Nightly rate for every night that is not a weekend night. Stating it is what gives the new listing a calendar: 365 nights are written from it, and that calendar is what a publish sends to the channel. Without a price the listing has no availability to publish, which Booking.com refuses with \"No availability pushed\".
     *
     * @return $this
     */
    public function setDefaultDailyPrice(?float $default_daily_price): static
    {
        if (is_null($default_daily_price)) {
            throw new InvalidArgumentException('non-nullable default_daily_price cannot be null');
        }
        $this->container['default_daily_price'] = $default_daily_price;

        return $this;
    }

    /**
     * Gets weekend_price
     *
     * @return float|null
     */
    public function getWeekendPrice(): ?float
    {
        return $this->container['weekend_price'];
    }

    /**
     * Sets weekend_price
     *
     * @param float|null $weekend_price Nightly rate for Saturday and Sunday nights (UTC). Omit it and those nights take `defaultDailyPrice`. It is the same rate the direct-booking quoter charges for a weekend night, so the calendar and a quote cannot disagree.
     *
     * @return $this
     */
    public function setWeekendPrice(?float $weekend_price): static
    {
        if (is_null($weekend_price)) {
            array_push($this->openAPINullablesSetToNull, 'weekend_price');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('weekend_price', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['weekend_price'] = $weekend_price;

        return $this;
    }

    /**
     * Gets price_per_extra_guest
     *
     * @return float|null
     */
    public function getPricePerExtraGuest(): ?float
    {
        return $this->container['price_per_extra_guest'];
    }

    /**
     * Sets price_per_extra_guest
     *
     * @param float|null $price_per_extra_guest Charged per guest above the number included in the nightly rate.
     *
     * @return $this
     */
    public function setPricePerExtraGuest(?float $price_per_extra_guest): static
    {
        if (is_null($price_per_extra_guest)) {
            array_push($this->openAPINullablesSetToNull, 'price_per_extra_guest');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('price_per_extra_guest', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['price_per_extra_guest'] = $price_per_extra_guest;

        return $this;
    }

    /**
     * Gets cleaning_fee
     *
     * @return float|null
     */
    public function getCleaningFee(): ?float
    {
        return $this->container['cleaning_fee'];
    }

    /**
     * Sets cleaning_fee
     *
     * @param float|null $cleaning_fee cleaning_fee
     *
     * @return $this
     */
    public function setCleaningFee(?float $cleaning_fee): static
    {
        if (is_null($cleaning_fee)) {
            throw new InvalidArgumentException('non-nullable cleaning_fee cannot be null');
        }
        $this->container['cleaning_fee'] = $cleaning_fee;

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
     * Gets check_in_time_start
     *
     * @return string|null
     */
    public function getCheckInTimeStart(): ?string
    {
        return $this->container['check_in_time_start'];
    }

    /**
     * Sets check_in_time_start
     *
     * @param string|null $check_in_time_start check_in_time_start
     *
     * @return $this
     */
    public function setCheckInTimeStart(?string $check_in_time_start): static
    {
        if (is_null($check_in_time_start)) {
            throw new InvalidArgumentException('non-nullable check_in_time_start cannot be null');
        }
        $this->container['check_in_time_start'] = $check_in_time_start;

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
     * @param string|null $check_out_time check_out_time
     *
     * @return $this
     */
    public function setCheckOutTime(?string $check_out_time): static
    {
        if (is_null($check_out_time)) {
            throw new InvalidArgumentException('non-nullable check_out_time cannot be null');
        }
        $this->container['check_out_time'] = $check_out_time;

        return $this;
    }

    /**
     * Gets allows_pets
     *
     * @return bool|null
     */
    public function getAllowsPets(): ?bool
    {
        return $this->container['allows_pets'];
    }

    /**
     * Sets allows_pets
     *
     * @param bool|null $allows_pets allows_pets
     *
     * @return $this
     */
    public function setAllowsPets(?bool $allows_pets): static
    {
        if (is_null($allows_pets)) {
            throw new InvalidArgumentException('non-nullable allows_pets cannot be null');
        }
        $this->container['allows_pets'] = $allows_pets;

        return $this;
    }

    /**
     * Gets allows_smoking
     *
     * @return bool|null
     */
    public function getAllowsSmoking(): ?bool
    {
        return $this->container['allows_smoking'];
    }

    /**
     * Sets allows_smoking
     *
     * @param bool|null $allows_smoking allows_smoking
     *
     * @return $this
     */
    public function setAllowsSmoking(?bool $allows_smoking): static
    {
        if (is_null($allows_smoking)) {
            throw new InvalidArgumentException('non-nullable allows_smoking cannot be null');
        }
        $this->container['allows_smoking'] = $allows_smoking;

        return $this;
    }

    /**
     * Gets allows_children
     *
     * @return bool|null
     */
    public function getAllowsChildren(): ?bool
    {
        return $this->container['allows_children'];
    }

    /**
     * Sets allows_children
     *
     * @param bool|null $allows_children allows_children
     *
     * @return $this
     */
    public function setAllowsChildren(?bool $allows_children): static
    {
        if (is_null($allows_children)) {
            throw new InvalidArgumentException('non-nullable allows_children cannot be null');
        }
        $this->container['allows_children'] = $allows_children;

        return $this;
    }

    /**
     * Gets allows_events
     *
     * @return bool|null
     */
    public function getAllowsEvents(): ?bool
    {
        return $this->container['allows_events'];
    }

    /**
     * Sets allows_events
     *
     * @param bool|null $allows_events allows_events
     *
     * @return $this
     */
    public function setAllowsEvents(?bool $allows_events): static
    {
        if (is_null($allows_events)) {
            throw new InvalidArgumentException('non-nullable allows_events cannot be null');
        }
        $this->container['allows_events'] = $allows_events;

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


