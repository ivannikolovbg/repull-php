<?php
/**
 * GetListing200Response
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
 * GetListing200Response Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class GetListing200Response implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'getListing_200_response';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'capabilities' => '\Repull\Model\ListingCapabilities',
        'kind' => 'string',
        'parent' => '\Repull\Model\ListingParent',
        'hotel' => '\Repull\Model\ListingHotel',
        'unit_count' => 'int',
        'units' => '\Repull\Model\ListingUnitsInner[]',
        'id' => 'string',
        'name' => 'string',
        'public_name' => 'string',
        'address' => '\Repull\Model\ListingAddress',
        'currency' => 'string',
        'latitude' => 'string',
        'longitude' => 'string',
        'thumbnail_url' => 'string',
        'status' => 'string',
        'channels' => '\Repull\Model\ListingChannel[]',
        'airbnb_access' => '\Repull\Model\AirbnbAccess',
        'airbnb_standing' => '\Repull\Model\AirbnbListingStanding',
        'amenities' => '\Repull\Model\ListingAmenity[]',
        'content' => '\Repull\Model\ListingContent',
        'details' => '\Repull\Model\ListingDetails',
        'rooms' => '\Repull\Model\ListingRoom[]',
        'policies' => '\Repull\Model\ListingPolicies',
        'rules' => '\Repull\Model\ListingRules',
        'pricing' => '\Repull\Model\ListingPricingSettings',
        'fees' => '\Repull\Model\ListingFee[]',
        'taxes' => '\Repull\Model\ListingTax[]',
        'photos' => '\Repull\Model\ListingContentPhoto[]',
        'created_at' => '\DateTime',
        'updated_at' => '\DateTime',
        'import_notice' => '\Repull\Model\ImportNotice'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'capabilities' => null,
        'kind' => null,
        'parent' => null,
        'hotel' => null,
        'unit_count' => null,
        'units' => null,
        'id' => null,
        'name' => null,
        'public_name' => null,
        'address' => null,
        'currency' => null,
        'latitude' => null,
        'longitude' => null,
        'thumbnail_url' => 'uri',
        'status' => null,
        'channels' => null,
        'airbnb_access' => null,
        'airbnb_standing' => null,
        'amenities' => null,
        'content' => null,
        'details' => null,
        'rooms' => null,
        'policies' => null,
        'rules' => null,
        'pricing' => null,
        'fees' => null,
        'taxes' => null,
        'photos' => null,
        'created_at' => 'date-time',
        'updated_at' => 'date-time',
        'import_notice' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'capabilities' => false,
        'kind' => false,
        'parent' => true,
        'hotel' => true,
        'unit_count' => false,
        'units' => false,
        'id' => false,
        'name' => false,
        'public_name' => true,
        'address' => false,
        'currency' => true,
        'latitude' => true,
        'longitude' => true,
        'thumbnail_url' => true,
        'status' => false,
        'channels' => false,
        'airbnb_access' => false,
        'airbnb_standing' => false,
        'amenities' => false,
        'content' => true,
        'details' => true,
        'rooms' => false,
        'policies' => true,
        'rules' => true,
        'pricing' => true,
        'fees' => false,
        'taxes' => false,
        'photos' => false,
        'created_at' => false,
        'updated_at' => false,
        'import_notice' => false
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
        'capabilities' => 'capabilities',
        'kind' => 'kind',
        'parent' => 'parent',
        'hotel' => 'hotel',
        'unit_count' => 'unitCount',
        'units' => 'units',
        'id' => 'id',
        'name' => 'name',
        'public_name' => 'publicName',
        'address' => 'address',
        'currency' => 'currency',
        'latitude' => 'latitude',
        'longitude' => 'longitude',
        'thumbnail_url' => 'thumbnailUrl',
        'status' => 'status',
        'channels' => 'channels',
        'airbnb_access' => 'airbnbAccess',
        'airbnb_standing' => 'airbnbStanding',
        'amenities' => 'amenities',
        'content' => 'content',
        'details' => 'details',
        'rooms' => 'rooms',
        'policies' => 'policies',
        'rules' => 'rules',
        'pricing' => 'pricing',
        'fees' => 'fees',
        'taxes' => 'taxes',
        'photos' => 'photos',
        'created_at' => 'createdAt',
        'updated_at' => 'updatedAt',
        'import_notice' => 'importNotice'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'capabilities' => 'setCapabilities',
        'kind' => 'setKind',
        'parent' => 'setParent',
        'hotel' => 'setHotel',
        'unit_count' => 'setUnitCount',
        'units' => 'setUnits',
        'id' => 'setId',
        'name' => 'setName',
        'public_name' => 'setPublicName',
        'address' => 'setAddress',
        'currency' => 'setCurrency',
        'latitude' => 'setLatitude',
        'longitude' => 'setLongitude',
        'thumbnail_url' => 'setThumbnailUrl',
        'status' => 'setStatus',
        'channels' => 'setChannels',
        'airbnb_access' => 'setAirbnbAccess',
        'airbnb_standing' => 'setAirbnbStanding',
        'amenities' => 'setAmenities',
        'content' => 'setContent',
        'details' => 'setDetails',
        'rooms' => 'setRooms',
        'policies' => 'setPolicies',
        'rules' => 'setRules',
        'pricing' => 'setPricing',
        'fees' => 'setFees',
        'taxes' => 'setTaxes',
        'photos' => 'setPhotos',
        'created_at' => 'setCreatedAt',
        'updated_at' => 'setUpdatedAt',
        'import_notice' => 'setImportNotice'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'capabilities' => 'getCapabilities',
        'kind' => 'getKind',
        'parent' => 'getParent',
        'hotel' => 'getHotel',
        'unit_count' => 'getUnitCount',
        'units' => 'getUnits',
        'id' => 'getId',
        'name' => 'getName',
        'public_name' => 'getPublicName',
        'address' => 'getAddress',
        'currency' => 'getCurrency',
        'latitude' => 'getLatitude',
        'longitude' => 'getLongitude',
        'thumbnail_url' => 'getThumbnailUrl',
        'status' => 'getStatus',
        'channels' => 'getChannels',
        'airbnb_access' => 'getAirbnbAccess',
        'airbnb_standing' => 'getAirbnbStanding',
        'amenities' => 'getAmenities',
        'content' => 'getContent',
        'details' => 'getDetails',
        'rooms' => 'getRooms',
        'policies' => 'getPolicies',
        'rules' => 'getRules',
        'pricing' => 'getPricing',
        'fees' => 'getFees',
        'taxes' => 'getTaxes',
        'photos' => 'getPhotos',
        'created_at' => 'getCreatedAt',
        'updated_at' => 'getUpdatedAt',
        'import_notice' => 'getImportNotice'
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

    public const KIND_HOME = 'home';
    public const KIND_ROOM_TYPE = 'room_type';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';
    public const STATUS_ARCHIVED = 'archived';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getKindAllowableValues()
    {
        return [
            self::KIND_HOME,
            self::KIND_ROOM_TYPE,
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
            self::STATUS_ACTIVE,
            self::STATUS_INACTIVE,
            self::STATUS_ARCHIVED,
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
        $this->setIfExists('capabilities', $data ?? [], null);
        $this->setIfExists('kind', $data ?? [], null);
        $this->setIfExists('parent', $data ?? [], null);
        $this->setIfExists('hotel', $data ?? [], null);
        $this->setIfExists('unit_count', $data ?? [], null);
        $this->setIfExists('units', $data ?? [], null);
        $this->setIfExists('id', $data ?? [], null);
        $this->setIfExists('name', $data ?? [], null);
        $this->setIfExists('public_name', $data ?? [], null);
        $this->setIfExists('address', $data ?? [], null);
        $this->setIfExists('currency', $data ?? [], null);
        $this->setIfExists('latitude', $data ?? [], null);
        $this->setIfExists('longitude', $data ?? [], null);
        $this->setIfExists('thumbnail_url', $data ?? [], null);
        $this->setIfExists('status', $data ?? [], null);
        $this->setIfExists('channels', $data ?? [], null);
        $this->setIfExists('airbnb_access', $data ?? [], null);
        $this->setIfExists('airbnb_standing', $data ?? [], null);
        $this->setIfExists('amenities', $data ?? [], null);
        $this->setIfExists('content', $data ?? [], null);
        $this->setIfExists('details', $data ?? [], null);
        $this->setIfExists('rooms', $data ?? [], null);
        $this->setIfExists('policies', $data ?? [], null);
        $this->setIfExists('rules', $data ?? [], null);
        $this->setIfExists('pricing', $data ?? [], null);
        $this->setIfExists('fees', $data ?? [], null);
        $this->setIfExists('taxes', $data ?? [], null);
        $this->setIfExists('photos', $data ?? [], null);
        $this->setIfExists('created_at', $data ?? [], null);
        $this->setIfExists('updated_at', $data ?? [], null);
        $this->setIfExists('import_notice', $data ?? [], null);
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

        $allowedValues = self::getKindAllowableValues();
        if (!is_null($this->container['kind']) && !in_array($this->container['kind'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'kind', must be one of '%s'",
                $this->container['kind'],
                implode("', '", $allowedValues)
            );
        }

        if (!is_null($this->container['unit_count']) && ($this->container['unit_count'] < 1)) {
            $invalidProperties[] = "invalid value for 'unit_count', must be bigger than or equal to 1.";
        }

        $allowedValues = self::getStatusAllowableValues();
        if (!is_null($this->container['status']) && !in_array($this->container['status'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'status', must be one of '%s'",
                $this->container['status'],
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
     * Gets capabilities
     *
     * @return \Repull\Model\ListingCapabilities|null
     */
    public function getCapabilities(): ?\Repull\Model\ListingCapabilities
    {
        return $this->container['capabilities'];
    }

    /**
     * Sets capabilities
     *
     * @param \Repull\Model\ListingCapabilities|null $capabilities capabilities
     *
     * @return $this
     */
    public function setCapabilities(?\Repull\Model\ListingCapabilities $capabilities): static
    {
        if (is_null($capabilities)) {
            throw new InvalidArgumentException('non-nullable capabilities cannot be null');
        }
        $this->container['capabilities'] = $capabilities;

        return $this;
    }

    /**
     * Gets kind
     *
     * @return string|null
     */
    public function getKind(): ?string
    {
        return $this->container['kind'];
    }

    /**
     * Sets kind
     *
     * @param string|null $kind `room_type` when the listing is a multi-unit listing — it sells several identical units (a hotel room type, a Guesty multi-unit listing, a Booking.com room with several rooms, an Airbnb multi-unit listing: `unitCount` > 1) — or is a hotel PMS room type; `home` otherwise. See the Hotels & multi-unit guide.
     *
     * @return $this
     */
    public function setKind(?string $kind): static
    {
        if (is_null($kind)) {
            throw new InvalidArgumentException('non-nullable kind cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['kind'] = $kind;

        return $this;
    }

    /**
     * Gets parent
     *
     * @return \Repull\Model\ListingParent|null
     */
    public function getParent(): ?\Repull\Model\ListingParent
    {
        return $this->container['parent'];
    }

    /**
     * Sets parent
     *
     * @param \Repull\Model\ListingParent|null $parent parent
     *
     * @return $this
     */
    public function setParent(?\Repull\Model\ListingParent $parent): static
    {
        if (is_null($parent)) {
            array_push($this->openAPINullablesSetToNull, 'parent');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('parent', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['parent'] = $parent;

        return $this;
    }

    /**
     * Gets hotel
     *
     * @return \Repull\Model\ListingHotel|null
     */
    public function getHotel(): ?\Repull\Model\ListingHotel
    {
        return $this->container['hotel'];
    }

    /**
     * Sets hotel
     *
     * @param \Repull\Model\ListingHotel|null $hotel hotel
     *
     * @return $this
     */
    public function setHotel(?\Repull\Model\ListingHotel $hotel): static
    {
        if (is_null($hotel)) {
            array_push($this->openAPINullablesSetToNull, 'hotel');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('hotel', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['hotel'] = $hotel;

        return $this;
    }

    /**
     * Gets unit_count
     *
     * @return int|null
     */
    public function getUnitCount(): ?int
    {
        return $this->container['unit_count'];
    }

    /**
     * Sets unit_count
     *
     * @param int|null $unit_count How many units (rooms) this listing sells: the hotel PMS rooms of the room type, the units of a Guesty multi-unit listing, the room count on Booking.com, the units Airbnb sells on this listing, or 1 for a home. Set it on an Airbnb listing with `PATCH /v1/listings/{id}` `{ \"unitCount\": N }` to turn on multi-unit writes. Units left per night are `availableUnits` on `GET /v1/availability/{propertyId}`, and which unit is free is `units` there.
     *
     * @return $this
     */
    public function setUnitCount(?int $unit_count): static
    {
        if (is_null($unit_count)) {
            throw new InvalidArgumentException('non-nullable unit_count cannot be null');
        }

        if (($unit_count < 1)) {
            throw new InvalidArgumentException('invalid value for $unit_count when calling GetListing200Response., must be bigger than or equal to 1.');
        }

        $this->container['unit_count'] = $unit_count;

        return $this;
    }

    /**
     * Gets units
     *
     * @return \Repull\Model\ListingUnitsInner[]|null
     */
    public function getUnits(): ?array
    {
        return $this->container['units'];
    }

    /**
     * Sets units
     *
     * @param \Repull\Model\ListingUnitsInner[]|null $units `GET /v1/listings/{id}` only. The units under the listing: a Mews or Cloudbeds room type's rooms, or a Guesty multi-unit listing's units; empty for a single home. Same items as `GET /v1/listings/{id}/units`.
     *
     * @return $this
     */
    public function setUnits(?array $units): static
    {
        if (is_null($units)) {
            throw new InvalidArgumentException('non-nullable units cannot be null');
        }
        $this->container['units'] = $units;

        return $this;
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
     * @param string|null $id Repull listing id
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
     * @param string|null $name The host's internal nickname for the listing.
     *
     * @return $this
     */
    public function setName(?string $name): static
    {
        if (is_null($name)) {
            throw new InvalidArgumentException('non-nullable name cannot be null');
        }
        $this->container['name'] = $name;

        return $this;
    }

    /**
     * Gets public_name
     *
     * @return string|null
     */
    public function getPublicName(): ?string
    {
        return $this->container['public_name'];
    }

    /**
     * Sets public_name
     *
     * @param string|null $public_name The title guests see on the channel (e.g. the Airbnb listing title). `name` is the host's internal nickname for the listing; show `publicName` in anything a guest or end user reads. Present on inactive rows too.
     *
     * @return $this
     */
    public function setPublicName(?string $public_name): static
    {
        if (is_null($public_name)) {
            array_push($this->openAPINullablesSetToNull, 'public_name');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('public_name', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['public_name'] = $public_name;

        return $this;
    }

    /**
     * Gets address
     *
     * @return \Repull\Model\ListingAddress|null
     */
    public function getAddress(): ?\Repull\Model\ListingAddress
    {
        return $this->container['address'];
    }

    /**
     * Sets address
     *
     * @param \Repull\Model\ListingAddress|null $address address
     *
     * @return $this
     */
    public function setAddress(?\Repull\Model\ListingAddress $address): static
    {
        if (is_null($address)) {
            throw new InvalidArgumentException('non-nullable address cannot be null');
        }
        $this->container['address'] = $address;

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
     * @param string|null $currency `GET /v1/listings/{id}` only. The listing's currency — what its calendar prices are in. Each channel reads prices in its own `channels[].channelCurrency`; when they differ, prices reach that channel only with FX conversion on (`channels[].fx`). See https://repull.dev/docs/currencies.
     *
     * @return $this
     */
    public function setCurrency(?string $currency): static
    {
        if (is_null($currency)) {
            array_push($this->openAPINullablesSetToNull, 'currency');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('currency', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['currency'] = $currency;

        return $this;
    }

    /**
     * Gets latitude
     *
     * @return string|null
     */
    public function getLatitude(): ?string
    {
        return $this->container['latitude'];
    }

    /**
     * Sets latitude
     *
     * @param string|null $latitude `GET /v1/listings/{id}` only. Map pin latitude in decimal degrees, as a string; the same value as `GET /v1/properties/{id}`. Null when the listing has no coordinates.
     *
     * @return $this
     */
    public function setLatitude(?string $latitude): static
    {
        if (is_null($latitude)) {
            array_push($this->openAPINullablesSetToNull, 'latitude');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('latitude', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['latitude'] = $latitude;

        return $this;
    }

    /**
     * Gets longitude
     *
     * @return string|null
     */
    public function getLongitude(): ?string
    {
        return $this->container['longitude'];
    }

    /**
     * Sets longitude
     *
     * @param string|null $longitude `GET /v1/listings/{id}` only. Map pin longitude in decimal degrees, as a string; the same value as `GET /v1/properties/{id}`. Null when the listing has no coordinates.
     *
     * @return $this
     */
    public function setLongitude(?string $longitude): static
    {
        if (is_null($longitude)) {
            array_push($this->openAPINullablesSetToNull, 'longitude');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('longitude', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['longitude'] = $longitude;

        return $this;
    }

    /**
     * Gets thumbnail_url
     *
     * @return string|null
     */
    public function getThumbnailUrl(): ?string
    {
        return $this->container['thumbnail_url'];
    }

    /**
     * Sets thumbnail_url
     *
     * @param string|null $thumbnail_url Cover photo URL. Always present on an active listing. On an **inactive** one it is present only when the caller passes `?include=thumbnail`; `null` means the listing has no cover photo stored, absent means the expansion was not requested.
     *
     * @return $this
     */
    public function setThumbnailUrl(?string $thumbnail_url): static
    {
        if (is_null($thumbnail_url)) {
            array_push($this->openAPINullablesSetToNull, 'thumbnail_url');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('thumbnail_url', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['thumbnail_url'] = $thumbnail_url;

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
            throw new InvalidArgumentException('non-nullable status cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['status'] = $status;

        return $this;
    }

    /**
     * Gets channels
     *
     * @return \Repull\Model\ListingChannel[]|null
     */
    public function getChannels(): ?array
    {
        return $this->container['channels'];
    }

    /**
     * Sets channels
     *
     * @param \Repull\Model\ListingChannel[]|null $channels Channels (Airbnb, Booking, VRBO, etc.) the listing is connected to.
     *
     * @return $this
     */
    public function setChannels(?array $channels): static
    {
        if (is_null($channels)) {
            throw new InvalidArgumentException('non-nullable channels cannot be null');
        }
        $this->container['channels'] = $channels;

        return $this;
    }

    /**
     * Gets airbnb_access
     *
     * @return \Repull\Model\AirbnbAccess|null
     */
    public function getAirbnbAccess(): ?\Repull\Model\AirbnbAccess
    {
        return $this->container['airbnb_access'];
    }

    /**
     * Sets airbnb_access
     *
     * @param \Repull\Model\AirbnbAccess|null $airbnb_access Airbnb listings: every account on the listing (owner and co-hosts), whether each is connected, and which one acts by default. `defaultAccount: null` means no connected account can reach the listing — connect one of `accounts`.
     *
     * @return $this
     */
    public function setAirbnbAccess(?\Repull\Model\AirbnbAccess $airbnb_access): static
    {
        if (is_null($airbnb_access)) {
            throw new InvalidArgumentException('non-nullable airbnb_access cannot be null');
        }
        $this->container['airbnb_access'] = $airbnb_access;

        return $this;
    }

    /**
     * Gets airbnb_standing
     *
     * @return \Repull\Model\AirbnbListingStanding|null
     */
    public function getAirbnbStanding(): ?\Repull\Model\AirbnbListingStanding
    {
        return $this->container['airbnb_standing'];
    }

    /**
     * Sets airbnb_standing
     *
     * @param \Repull\Model\AirbnbListingStanding|null $airbnb_standing Airbnb listings: Guest Favorite, quality score and Superhost. Absent on a listing with no Airbnb connection.
     *
     * @return $this
     */
    public function setAirbnbStanding(?\Repull\Model\AirbnbListingStanding $airbnb_standing): static
    {
        if (is_null($airbnb_standing)) {
            throw new InvalidArgumentException('non-nullable airbnb_standing cannot be null');
        }
        $this->container['airbnb_standing'] = $airbnb_standing;

        return $this;
    }

    /**
     * Gets amenities
     *
     * @return \Repull\Model\ListingAmenity[]|null
     */
    public function getAmenities(): ?array
    {
        return $this->container['amenities'];
    }

    /**
     * Sets amenities
     *
     * @param \Repull\Model\ListingAmenity[]|null $amenities Amenity rows for the listing. **Only present when the caller passes `?include=amenities`.** Empty array (`[]`) when the listing has no amenity rows.
     *
     * @return $this
     */
    public function setAmenities(?array $amenities): static
    {
        if (is_null($amenities)) {
            throw new InvalidArgumentException('non-nullable amenities cannot be null');
        }
        $this->container['amenities'] = $amenities;

        return $this;
    }

    /**
     * Gets content
     *
     * @return \Repull\Model\ListingContent|null
     */
    public function getContent(): ?\Repull\Model\ListingContent
    {
        return $this->container['content'];
    }

    /**
     * Sets content
     *
     * @param \Repull\Model\ListingContent|null $content **Only present when the caller passes `?include=content`.** Sourced from `listings_descriptions` for the `en` locale. `null` when the listing has no description row stored (vs the field being absent — that signals the caller did not opt into the expansion).
     *
     * @return $this
     */
    public function setContent(?\Repull\Model\ListingContent $content): static
    {
        if (is_null($content)) {
            array_push($this->openAPINullablesSetToNull, 'content');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('content', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['content'] = $content;

        return $this;
    }

    /**
     * Gets details
     *
     * @return \Repull\Model\ListingDetails|null
     */
    public function getDetails(): ?\Repull\Model\ListingDetails
    {
        return $this->container['details'];
    }

    /**
     * Sets details
     *
     * @param \Repull\Model\ListingDetails|null $details **Only present when the caller passes `?include=details`.** Sourced from `listings_details`. `null` when the listing has no details row stored (vs the field being absent — that signals the caller did not opt into the expansion).
     *
     * @return $this
     */
    public function setDetails(?\Repull\Model\ListingDetails $details): static
    {
        if (is_null($details)) {
            array_push($this->openAPINullablesSetToNull, 'details');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('details', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['details'] = $details;

        return $this;
    }

    /**
     * Gets rooms
     *
     * @return \Repull\Model\ListingRoom[]|null
     */
    public function getRooms(): ?array
    {
        return $this->container['rooms'];
    }

    /**
     * Sets rooms
     *
     * @param \Repull\Model\ListingRoom[]|null $rooms **Only present with `?include=rooms`.** Each room and its beds. `[]` when none are stored.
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
     * Gets policies
     *
     * @return \Repull\Model\ListingPolicies|null
     */
    public function getPolicies(): ?\Repull\Model\ListingPolicies
    {
        return $this->container['policies'];
    }

    /**
     * Sets policies
     *
     * @param \Repull\Model\ListingPolicies|null $policies **Only present with `?include=policies`.** Cancellation, house rules, check-in and check-out, pets/smoking/events/children, quiet hours, deposit.
     *
     * @return $this
     */
    public function setPolicies(?\Repull\Model\ListingPolicies $policies): static
    {
        if (is_null($policies)) {
            array_push($this->openAPINullablesSetToNull, 'policies');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('policies', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['policies'] = $policies;

        return $this;
    }

    /**
     * Gets rules
     *
     * @return \Repull\Model\ListingRules|null
     */
    public function getRules(): ?\Repull\Model\ListingRules
    {
        return $this->container['rules'];
    }

    /**
     * Sets rules
     *
     * @param \Repull\Model\ListingRules|null $rules **Only present with `?include=rules`.** Stay rules: min/max nights, booking window, advance notice, preparation time, and whether booking requests are allowed.
     *
     * @return $this
     */
    public function setRules(?\Repull\Model\ListingRules $rules): static
    {
        if (is_null($rules)) {
            array_push($this->openAPINullablesSetToNull, 'rules');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('rules', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['rules'] = $rules;

        return $this;
    }

    /**
     * Gets pricing
     *
     * @return \Repull\Model\ListingPricingSettings|null
     */
    public function getPricing(): ?\Repull\Model\ListingPricingSettings
    {
        return $this->container['pricing'];
    }

    /**
     * Sets pricing
     *
     * @param \Repull\Model\ListingPricingSettings|null $pricing **Only present with `?include=pricing`.** Standing prices: base and weekend rate, cleaning and extra-guest fees, deposit, weekly/monthly discounts. `null` when none are stored.
     *
     * @return $this
     */
    public function setPricing(?\Repull\Model\ListingPricingSettings $pricing): static
    {
        if (is_null($pricing)) {
            array_push($this->openAPINullablesSetToNull, 'pricing');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('pricing', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['pricing'] = $pricing;

        return $this;
    }

    /**
     * Gets fees
     *
     * @return \Repull\Model\ListingFee[]|null
     */
    public function getFees(): ?array
    {
        return $this->container['fees'];
    }

    /**
     * Sets fees
     *
     * @param \Repull\Model\ListingFee[]|null $fees **Only present with `?include=fees`.** Every fee, the cleaning fee included, whatever channel or PMS it came from. `[]` when none.
     *
     * @return $this
     */
    public function setFees(?array $fees): static
    {
        if (is_null($fees)) {
            throw new InvalidArgumentException('non-nullable fees cannot be null');
        }
        $this->container['fees'] = $fees;

        return $this;
    }

    /**
     * Gets taxes
     *
     * @return \Repull\Model\ListingTax[]|null
     */
    public function getTaxes(): ?array
    {
        return $this->container['taxes'];
    }

    /**
     * Sets taxes
     *
     * @param \Repull\Model\ListingTax[]|null $taxes **Only present with `?include=taxes`.** Taxes charged to the guest. `[]` when none.
     *
     * @return $this
     */
    public function setTaxes(?array $taxes): static
    {
        if (is_null($taxes)) {
            throw new InvalidArgumentException('non-nullable taxes cannot be null');
        }
        $this->container['taxes'] = $taxes;

        return $this;
    }

    /**
     * Gets photos
     *
     * @return \Repull\Model\ListingContentPhoto[]|null
     */
    public function getPhotos(): ?array
    {
        return $this->container['photos'];
    }

    /**
     * Sets photos
     *
     * @param \Repull\Model\ListingContentPhoto[]|null $photos **Only present with `?include=photos`.** The listing photos in display order.
     *
     * @return $this
     */
    public function setPhotos(?array $photos): static
    {
        if (is_null($photos)) {
            throw new InvalidArgumentException('non-nullable photos cannot be null');
        }
        $this->container['photos'] = $photos;

        return $this;
    }

    /**
     * Gets created_at
     *
     * @return \DateTime|null
     */
    public function getCreatedAt(): ?\DateTime
    {
        return $this->container['created_at'];
    }

    /**
     * Sets created_at
     *
     * @param \DateTime|null $created_at created_at
     *
     * @return $this
     */
    public function setCreatedAt(?\DateTime $created_at): static
    {
        if (is_null($created_at)) {
            throw new InvalidArgumentException('non-nullable created_at cannot be null');
        }
        $this->container['created_at'] = $created_at;

        return $this;
    }

    /**
     * Gets updated_at
     *
     * @return \DateTime|null
     */
    public function getUpdatedAt(): ?\DateTime
    {
        return $this->container['updated_at'];
    }

    /**
     * Sets updated_at
     *
     * @param \DateTime|null $updated_at updated_at
     *
     * @return $this
     */
    public function setUpdatedAt(?\DateTime $updated_at): static
    {
        if (is_null($updated_at)) {
            throw new InvalidArgumentException('non-nullable updated_at cannot be null');
        }
        $this->container['updated_at'] = $updated_at;

        return $this;
    }

    /**
     * Gets import_notice
     *
     * @return \Repull\Model\ImportNotice|null
     */
    public function getImportNotice(): ?\Repull\Model\ImportNotice
    {
        return $this->container['import_notice'];
    }

    /**
     * Sets import_notice
     *
     * @param \Repull\Model\ImportNotice|null $import_notice import_notice
     *
     * @return $this
     */
    public function setImportNotice(?\Repull\Model\ImportNotice $import_notice): static
    {
        if (is_null($import_notice)) {
            throw new InvalidArgumentException('non-nullable import_notice cannot be null');
        }
        $this->container['import_notice'] = $import_notice;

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


