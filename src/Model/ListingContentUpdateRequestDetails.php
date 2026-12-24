<?php
/**
 * ListingContentUpdateRequestDetails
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
 * ListingContentUpdateRequestDetails Class Doc Comment
 *
 * @description What KIND of property this is. The publish path reads all three on every push, so setting them here is the update path for a listing that already exists — &#x60;POST /v1/listings&#x60; could only set the type at creation. Airbnb may lock these on an established listing; the publish response reports that in &#x60;lockedFields&#x60;.
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class ListingContentUpdateRequestDetails implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'ListingContentUpdateRequest_details';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'property_type' => 'string',
        'property_type_category' => 'string',
        'room_type_category' => 'string',
        'wifi_network' => 'string',
        'wifi_password' => 'string',
        'house_manual' => 'string',
        'directions' => 'string',
        'property_size' => '\Repull\Model\ListingContentUpdateRequestDetailsPropertySize',
        'year_built' => 'int',
        'number_of_floors' => 'int',
        'listing_floor' => 'int'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'property_type' => null,
        'property_type_category' => null,
        'room_type_category' => null,
        'wifi_network' => null,
        'wifi_password' => null,
        'house_manual' => null,
        'directions' => null,
        'property_size' => null,
        'year_built' => null,
        'number_of_floors' => null,
        'listing_floor' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'property_type' => true,
        'property_type_category' => true,
        'room_type_category' => true,
        'wifi_network' => true,
        'wifi_password' => true,
        'house_manual' => true,
        'directions' => true,
        'property_size' => true,
        'year_built' => true,
        'number_of_floors' => true,
        'listing_floor' => true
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
        'property_type' => 'propertyType',
        'property_type_category' => 'propertyTypeCategory',
        'room_type_category' => 'roomTypeCategory',
        'wifi_network' => 'wifiNetwork',
        'wifi_password' => 'wifiPassword',
        'house_manual' => 'houseManual',
        'directions' => 'directions',
        'property_size' => 'propertySize',
        'year_built' => 'yearBuilt',
        'number_of_floors' => 'numberOfFloors',
        'listing_floor' => 'listingFloor'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'property_type' => 'setPropertyType',
        'property_type_category' => 'setPropertyTypeCategory',
        'room_type_category' => 'setRoomTypeCategory',
        'wifi_network' => 'setWifiNetwork',
        'wifi_password' => 'setWifiPassword',
        'house_manual' => 'setHouseManual',
        'directions' => 'setDirections',
        'property_size' => 'setPropertySize',
        'year_built' => 'setYearBuilt',
        'number_of_floors' => 'setNumberOfFloors',
        'listing_floor' => 'setListingFloor'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'property_type' => 'getPropertyType',
        'property_type_category' => 'getPropertyTypeCategory',
        'room_type_category' => 'getRoomTypeCategory',
        'wifi_network' => 'getWifiNetwork',
        'wifi_password' => 'getWifiPassword',
        'house_manual' => 'getHouseManual',
        'directions' => 'getDirections',
        'property_size' => 'getPropertySize',
        'year_built' => 'getYearBuilt',
        'number_of_floors' => 'getNumberOfFloors',
        'listing_floor' => 'getListingFloor'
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
        $this->setIfExists('property_type', $data ?? [], null);
        $this->setIfExists('property_type_category', $data ?? [], null);
        $this->setIfExists('room_type_category', $data ?? [], null);
        $this->setIfExists('wifi_network', $data ?? [], null);
        $this->setIfExists('wifi_password', $data ?? [], null);
        $this->setIfExists('house_manual', $data ?? [], null);
        $this->setIfExists('directions', $data ?? [], null);
        $this->setIfExists('property_size', $data ?? [], null);
        $this->setIfExists('year_built', $data ?? [], null);
        $this->setIfExists('number_of_floors', $data ?? [], null);
        $this->setIfExists('listing_floor', $data ?? [], null);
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

        $allowedValues = self::getRoomTypeCategoryAllowableValues();
        if (!is_null($this->container['room_type_category']) && !in_array($this->container['room_type_category'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'room_type_category', must be one of '%s'",
                $this->container['room_type_category'],
                implode("', '", $allowedValues)
            );
        }

        if (!is_null($this->container['wifi_network']) && (mb_strlen($this->container['wifi_network']) > 255)) {
            $invalidProperties[] = "invalid value for 'wifi_network', the character length must be smaller than or equal to 255.";
        }

        if (!is_null($this->container['wifi_password']) && (mb_strlen($this->container['wifi_password']) > 255)) {
            $invalidProperties[] = "invalid value for 'wifi_password', the character length must be smaller than or equal to 255.";
        }

        if (!is_null($this->container['number_of_floors']) && ($this->container['number_of_floors'] < 1)) {
            $invalidProperties[] = "invalid value for 'number_of_floors', must be bigger than or equal to 1.";
        }

        if (!is_null($this->container['listing_floor']) && ($this->container['listing_floor'] < 0)) {
            $invalidProperties[] = "invalid value for 'listing_floor', must be bigger than or equal to 0.";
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
     * @param string|null $property_type Free-form property type; mapped to Airbnb's property-type group at publish time.
     *
     * @return $this
     */
    public function setPropertyType(?string $property_type): static
    {
        if (is_null($property_type)) {
            array_push($this->openAPINullablesSetToNull, 'property_type');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('property_type', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['property_type'] = $property_type;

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
     * @param string|null $property_type_category Airbnb's `property_type_category`, e.g. `apartment`, `condominium`, `townhouse`.
     *
     * @return $this
     */
    public function setPropertyTypeCategory(?string $property_type_category): static
    {
        if (is_null($property_type_category)) {
            array_push($this->openAPINullablesSetToNull, 'property_type_category');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('property_type_category', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['property_type_category'] = $property_type_category;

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
     * @param string|null $room_type_category What the guest gets of the property.
     *
     * @return $this
     */
    public function setRoomTypeCategory(?string $room_type_category): static
    {
        if (is_null($room_type_category)) {
            array_push($this->openAPINullablesSetToNull, 'room_type_category');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('room_type_category', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['room_type_category'] = $room_type_category;

        return $this;
    }

    /**
     * Gets wifi_network
     *
     * @return string|null
     */
    public function getWifiNetwork(): ?string
    {
        return $this->container['wifi_network'];
    }

    /**
     * Sets wifi_network
     *
     * @param string|null $wifi_network WiFi network name, sent to Airbnb with the listing details.
     *
     * @return $this
     */
    public function setWifiNetwork(?string $wifi_network): static
    {
        if (is_null($wifi_network)) {
            array_push($this->openAPINullablesSetToNull, 'wifi_network');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('wifi_network', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        if (!is_null($wifi_network) && (mb_strlen($wifi_network) > 255)) {
            throw new InvalidArgumentException('invalid length for $wifi_network when calling ListingContentUpdateRequestDetails., must be smaller than or equal to 255.');
        }

        $this->container['wifi_network'] = $wifi_network;

        return $this;
    }

    /**
     * Gets wifi_password
     *
     * @return string|null
     */
    public function getWifiPassword(): ?string
    {
        return $this->container['wifi_password'];
    }

    /**
     * Sets wifi_password
     *
     * @param string|null $wifi_password WiFi password, sent to Airbnb with the listing details.
     *
     * @return $this
     */
    public function setWifiPassword(?string $wifi_password): static
    {
        if (is_null($wifi_password)) {
            array_push($this->openAPINullablesSetToNull, 'wifi_password');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('wifi_password', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        if (!is_null($wifi_password) && (mb_strlen($wifi_password) > 255)) {
            throw new InvalidArgumentException('invalid length for $wifi_password when calling ListingContentUpdateRequestDetails., must be smaller than or equal to 255.');
        }

        $this->container['wifi_password'] = $wifi_password;

        return $this;
    }

    /**
     * Gets house_manual
     *
     * @return string|null
     */
    public function getHouseManual(): ?string
    {
        return $this->container['house_manual'];
    }

    /**
     * Sets house_manual
     *
     * @param string|null $house_manual House manual guests see after booking.
     *
     * @return $this
     */
    public function setHouseManual(?string $house_manual): static
    {
        if (is_null($house_manual)) {
            array_push($this->openAPINullablesSetToNull, 'house_manual');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('house_manual', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['house_manual'] = $house_manual;

        return $this;
    }

    /**
     * Gets directions
     *
     * @return string|null
     */
    public function getDirections(): ?string
    {
        return $this->container['directions'];
    }

    /**
     * Sets directions
     *
     * @param string|null $directions Directions to the property guests see after booking.
     *
     * @return $this
     */
    public function setDirections(?string $directions): static
    {
        if (is_null($directions)) {
            array_push($this->openAPINullablesSetToNull, 'directions');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('directions', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['directions'] = $directions;

        return $this;
    }

    /**
     * Gets property_size
     *
     * @return \Repull\Model\ListingContentUpdateRequestDetailsPropertySize|null
     */
    public function getPropertySize(): ?\Repull\Model\ListingContentUpdateRequestDetailsPropertySize
    {
        return $this->container['property_size'];
    }

    /**
     * Sets property_size
     *
     * @param \Repull\Model\ListingContentUpdateRequestDetailsPropertySize|null $property_size property_size
     *
     * @return $this
     */
    public function setPropertySize(?\Repull\Model\ListingContentUpdateRequestDetailsPropertySize $property_size): static
    {
        if (is_null($property_size)) {
            array_push($this->openAPINullablesSetToNull, 'property_size');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('property_size', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['property_size'] = $property_size;

        return $this;
    }

    /**
     * Gets year_built
     *
     * @return int|null
     */
    public function getYearBuilt(): ?int
    {
        return $this->container['year_built'];
    }

    /**
     * Sets year_built
     *
     * @param int|null $year_built Year the building was built.
     *
     * @return $this
     */
    public function setYearBuilt(?int $year_built): static
    {
        if (is_null($year_built)) {
            array_push($this->openAPINullablesSetToNull, 'year_built');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('year_built', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['year_built'] = $year_built;

        return $this;
    }

    /**
     * Gets number_of_floors
     *
     * @return int|null
     */
    public function getNumberOfFloors(): ?int
    {
        return $this->container['number_of_floors'];
    }

    /**
     * Sets number_of_floors
     *
     * @param int|null $number_of_floors Floors in the building.
     *
     * @return $this
     */
    public function setNumberOfFloors(?int $number_of_floors): static
    {
        if (is_null($number_of_floors)) {
            array_push($this->openAPINullablesSetToNull, 'number_of_floors');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('number_of_floors', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }

        if (!is_null($number_of_floors) && ($number_of_floors < 1)) {
            throw new InvalidArgumentException('invalid value for $number_of_floors when calling ListingContentUpdateRequestDetails., must be bigger than or equal to 1.');
        }

        $this->container['number_of_floors'] = $number_of_floors;

        return $this;
    }

    /**
     * Gets listing_floor
     *
     * @return int|null
     */
    public function getListingFloor(): ?int
    {
        return $this->container['listing_floor'];
    }

    /**
     * Sets listing_floor
     *
     * @param int|null $listing_floor Floor the listing is on (0 = ground floor).
     *
     * @return $this
     */
    public function setListingFloor(?int $listing_floor): static
    {
        if (is_null($listing_floor)) {
            array_push($this->openAPINullablesSetToNull, 'listing_floor');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('listing_floor', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }

        if (!is_null($listing_floor) && ($listing_floor < 0)) {
            throw new InvalidArgumentException('invalid value for $listing_floor when calling ListingContentUpdateRequestDetails., must be bigger than or equal to 0.');
        }

        $this->container['listing_floor'] = $listing_floor;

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


