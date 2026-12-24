<?php
/**
 * ExpediaRoomTypeInput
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
 * ExpediaRoomTypeInput Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class ExpediaRoomTypeInput implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'ExpediaRoomTypeInput';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'room_type_id' => 'string',
        'room_type' => 'string',
        'units' => 'int',
        'bedrooms' => 'int',
        'living_rooms' => 'int',
        'max_occupancy' => 'int',
        'base_rate' => 'float',
        'spaces' => '\Repull\Model\ExpediaRoomTypeInputSpacesInner[]',
        'amenities' => 'array<string,\Repull\Model\ExpediaRoomTypeInputAmenitiesValueInner[]>'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'room_type_id' => null,
        'room_type' => null,
        'units' => null,
        'bedrooms' => null,
        'living_rooms' => null,
        'max_occupancy' => null,
        'base_rate' => null,
        'spaces' => null,
        'amenities' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'room_type_id' => false,
        'room_type' => false,
        'units' => false,
        'bedrooms' => false,
        'living_rooms' => false,
        'max_occupancy' => false,
        'base_rate' => false,
        'spaces' => false,
        'amenities' => false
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
        'room_type_id' => 'roomTypeId',
        'room_type' => 'roomType',
        'units' => 'units',
        'bedrooms' => 'bedrooms',
        'living_rooms' => 'livingRooms',
        'max_occupancy' => 'maxOccupancy',
        'base_rate' => 'baseRate',
        'spaces' => 'spaces',
        'amenities' => 'amenities'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'room_type_id' => 'setRoomTypeId',
        'room_type' => 'setRoomType',
        'units' => 'setUnits',
        'bedrooms' => 'setBedrooms',
        'living_rooms' => 'setLivingRooms',
        'max_occupancy' => 'setMaxOccupancy',
        'base_rate' => 'setBaseRate',
        'spaces' => 'setSpaces',
        'amenities' => 'setAmenities'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'room_type_id' => 'getRoomTypeId',
        'room_type' => 'getRoomType',
        'units' => 'getUnits',
        'bedrooms' => 'getBedrooms',
        'living_rooms' => 'getLivingRooms',
        'max_occupancy' => 'getMaxOccupancy',
        'base_rate' => 'getBaseRate',
        'spaces' => 'getSpaces',
        'amenities' => 'getAmenities'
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
        $this->setIfExists('room_type_id', $data ?? [], null);
        $this->setIfExists('room_type', $data ?? [], 'condo');
        $this->setIfExists('units', $data ?? [], null);
        $this->setIfExists('bedrooms', $data ?? [], 1);
        $this->setIfExists('living_rooms', $data ?? [], 0);
        $this->setIfExists('max_occupancy', $data ?? [], null);
        $this->setIfExists('base_rate', $data ?? [], null);
        $this->setIfExists('spaces', $data ?? [], null);
        $this->setIfExists('amenities', $data ?? [], null);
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

        if ($this->container['units'] === null) {
            $invalidProperties[] = "'units' can't be null";
        }
        if (($this->container['units'] < 1)) {
            $invalidProperties[] = "invalid value for 'units', must be bigger than or equal to 1.";
        }

        if ($this->container['max_occupancy'] === null) {
            $invalidProperties[] = "'max_occupancy' can't be null";
        }
        if ($this->container['spaces'] === null) {
            $invalidProperties[] = "'spaces' can't be null";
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
     * Gets room_type_id
     *
     * @return string|null
     */
    public function getRoomTypeId(): ?string
    {
        return $this->container['room_type_id'];
    }

    /**
     * Sets room_type_id
     *
     * @param string|null $room_type_id Update this room type; omit to create one.
     *
     * @return $this
     */
    public function setRoomTypeId(?string $room_type_id): static
    {
        if (is_null($room_type_id)) {
            throw new InvalidArgumentException('non-nullable room_type_id cannot be null');
        }
        $this->container['room_type_id'] = $room_type_id;

        return $this;
    }

    /**
     * Gets room_type
     *
     * @return string|null
     */
    public function getRoomType(): ?string
    {
        return $this->container['room_type'];
    }

    /**
     * Sets room_type
     *
     * @param string|null $room_type apartment, bungalow, cabin, chalet, condo, cottage, duplex, house, loft, penthouse, room, studio, studio_suite, suite, townhome, villa (and the hotel room types: single_room, double_room, twin_room, double_or_twin_room, triple_room, quadruple_room…).
     *
     * @return $this
     */
    public function setRoomType(?string $room_type): static
    {
        if (is_null($room_type)) {
            throw new InvalidArgumentException('non-nullable room_type cannot be null');
        }
        $this->container['room_type'] = $room_type;

        return $this;
    }

    /**
     * Gets units
     *
     * @return int
     */
    public function getUnits(): int
    {
        return $this->container['units'];
    }

    /**
     * Sets units
     *
     * @param int $units How many identical units this room type sells. Each maps to one of your listings.
     *
     * @return $this
     */
    public function setUnits(int $units): static
    {
        if (is_null($units)) {
            throw new InvalidArgumentException('non-nullable units cannot be null');
        }

        if (($units < 1)) {
            throw new InvalidArgumentException('invalid value for $units when calling ExpediaRoomTypeInput., must be bigger than or equal to 1.');
        }

        $this->container['units'] = $units;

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
     * Gets living_rooms
     *
     * @return int|null
     */
    public function getLivingRooms(): ?int
    {
        return $this->container['living_rooms'];
    }

    /**
     * Sets living_rooms
     *
     * @param int|null $living_rooms living_rooms
     *
     * @return $this
     */
    public function setLivingRooms(?int $living_rooms): static
    {
        if (is_null($living_rooms)) {
            throw new InvalidArgumentException('non-nullable living_rooms cannot be null');
        }
        $this->container['living_rooms'] = $living_rooms;

        return $this;
    }

    /**
     * Gets max_occupancy
     *
     * @return int
     */
    public function getMaxOccupancy(): int
    {
        return $this->container['max_occupancy'];
    }

    /**
     * Sets max_occupancy
     *
     * @param int $max_occupancy max_occupancy
     *
     * @return $this
     */
    public function setMaxOccupancy(int $max_occupancy): static
    {
        if (is_null($max_occupancy)) {
            throw new InvalidArgumentException('non-nullable max_occupancy cannot be null');
        }
        $this->container['max_occupancy'] = $max_occupancy;

        return $this;
    }

    /**
     * Gets base_rate
     *
     * @return float|null
     */
    public function getBaseRate(): ?float
    {
        return $this->container['base_rate'];
    }

    /**
     * Sets base_rate
     *
     * @param float|null $base_rate Nightly base rate in the property's currency. Once sync is on, the mapped listings' prices replace it night by night.
     *
     * @return $this
     */
    public function setBaseRate(?float $base_rate): static
    {
        if (is_null($base_rate)) {
            throw new InvalidArgumentException('non-nullable base_rate cannot be null');
        }
        $this->container['base_rate'] = $base_rate;

        return $this;
    }

    /**
     * Gets spaces
     *
     * @return \Repull\Model\ExpediaRoomTypeInputSpacesInner[]
     */
    public function getSpaces(): array
    {
        return $this->container['spaces'];
    }

    /**
     * Sets spaces
     *
     * @param \Repull\Model\ExpediaRoomTypeInputSpacesInner[] $spaces Rooms and their beds.
     *
     * @return $this
     */
    public function setSpaces(array $spaces): static
    {
        if (is_null($spaces)) {
            throw new InvalidArgumentException('non-nullable spaces cannot be null');
        }
        $this->container['spaces'] = $spaces;

        return $this;
    }

    /**
     * Gets amenities
     *
     * @return array<string,\Repull\Model\ExpediaRoomTypeInputAmenitiesValueInner[]>|null
     */
    public function getAmenities(): ?array
    {
        return $this->container['amenities'];
    }

    /**
     * Sets amenities
     *
     * @param array<string,\Repull\Model\ExpediaRoomTypeInputAmenitiesValueInner[]>|null $amenities Room amenities by Partner Central group (`bathroom-pco`, `kitchen-pco`, `climateControl-pco`, `roomView-pco`, …).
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


