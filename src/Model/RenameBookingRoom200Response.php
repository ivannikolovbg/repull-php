<?php
/**
 * RenameBookingRoom200Response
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
 * RenameBookingRoom200Response Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class RenameBookingRoom200Response implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'rename_booking_room_200_response';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'hotel_id' => 'string',
        'listing_id' => 'string',
        'room_id' => 'string',
        'room_name' => 'string',
        'unit_name_id' => 'string',
        'unit_type_id' => 'string',
        'unit_type_name' => 'string',
        'bedrooms' => 'int',
        'changed' => 'string[]',
        'stored' => 'bool',
        'previous' => 'object',
        'occupancy' => '\Repull\Model\BookingRoomSettingsResponseOccupancy',
        'bathrooms' => '\Repull\Model\BookingRoomSettingsResponseBathroomsInner[]',
        'errors' => 'array<string,string>',
        'stored_on_listing_id' => 'string',
        'import_notice' => '\Repull\Model\ImportNotice'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'hotel_id' => null,
        'listing_id' => null,
        'room_id' => null,
        'room_name' => null,
        'unit_name_id' => null,
        'unit_type_id' => null,
        'unit_type_name' => null,
        'bedrooms' => null,
        'changed' => null,
        'stored' => null,
        'previous' => null,
        'occupancy' => null,
        'bathrooms' => null,
        'errors' => null,
        'stored_on_listing_id' => null,
        'import_notice' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'hotel_id' => false,
        'listing_id' => false,
        'room_id' => false,
        'room_name' => true,
        'unit_name_id' => true,
        'unit_type_id' => true,
        'unit_type_name' => true,
        'bedrooms' => false,
        'changed' => false,
        'stored' => false,
        'previous' => false,
        'occupancy' => false,
        'bathrooms' => false,
        'errors' => true,
        'stored_on_listing_id' => true,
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
        'hotel_id' => 'hotelId',
        'listing_id' => 'listingId',
        'room_id' => 'roomId',
        'room_name' => 'roomName',
        'unit_name_id' => 'unitNameId',
        'unit_type_id' => 'unitTypeId',
        'unit_type_name' => 'unitTypeName',
        'bedrooms' => 'bedrooms',
        'changed' => 'changed',
        'stored' => 'stored',
        'previous' => 'previous',
        'occupancy' => 'occupancy',
        'bathrooms' => 'bathrooms',
        'errors' => 'errors',
        'stored_on_listing_id' => 'storedOnListingId',
        'import_notice' => 'importNotice'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'hotel_id' => 'setHotelId',
        'listing_id' => 'setListingId',
        'room_id' => 'setRoomId',
        'room_name' => 'setRoomName',
        'unit_name_id' => 'setUnitNameId',
        'unit_type_id' => 'setUnitTypeId',
        'unit_type_name' => 'setUnitTypeName',
        'bedrooms' => 'setBedrooms',
        'changed' => 'setChanged',
        'stored' => 'setStored',
        'previous' => 'setPrevious',
        'occupancy' => 'setOccupancy',
        'bathrooms' => 'setBathrooms',
        'errors' => 'setErrors',
        'stored_on_listing_id' => 'setStoredOnListingId',
        'import_notice' => 'setImportNotice'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'hotel_id' => 'getHotelId',
        'listing_id' => 'getListingId',
        'room_id' => 'getRoomId',
        'room_name' => 'getRoomName',
        'unit_name_id' => 'getUnitNameId',
        'unit_type_id' => 'getUnitTypeId',
        'unit_type_name' => 'getUnitTypeName',
        'bedrooms' => 'getBedrooms',
        'changed' => 'getChanged',
        'stored' => 'getStored',
        'previous' => 'getPrevious',
        'occupancy' => 'getOccupancy',
        'bathrooms' => 'getBathrooms',
        'errors' => 'getErrors',
        'stored_on_listing_id' => 'getStoredOnListingId',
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

    public const CHANGED_NAME = 'name';
    public const CHANGED_OCCUPANCY = 'occupancy';
    public const CHANGED_BATHROOMS = 'bathrooms';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getChangedAllowableValues()
    {
        return [
            self::CHANGED_NAME,
            self::CHANGED_OCCUPANCY,
            self::CHANGED_BATHROOMS,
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
        $this->setIfExists('hotel_id', $data ?? [], null);
        $this->setIfExists('listing_id', $data ?? [], null);
        $this->setIfExists('room_id', $data ?? [], null);
        $this->setIfExists('room_name', $data ?? [], null);
        $this->setIfExists('unit_name_id', $data ?? [], null);
        $this->setIfExists('unit_type_id', $data ?? [], null);
        $this->setIfExists('unit_type_name', $data ?? [], null);
        $this->setIfExists('bedrooms', $data ?? [], null);
        $this->setIfExists('changed', $data ?? [], null);
        $this->setIfExists('stored', $data ?? [], null);
        $this->setIfExists('previous', $data ?? [], null);
        $this->setIfExists('occupancy', $data ?? [], null);
        $this->setIfExists('bathrooms', $data ?? [], null);
        $this->setIfExists('errors', $data ?? [], null);
        $this->setIfExists('stored_on_listing_id', $data ?? [], null);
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
     * Gets room_name
     *
     * @return string|null
     */
    public function getRoomName(): ?string
    {
        return $this->container['room_name'];
    }

    /**
     * Sets room_name
     *
     * @param string|null $room_name The name Booking.com now shows for the room.
     *
     * @return $this
     */
    public function setRoomName(?string $room_name): static
    {
        if (is_null($room_name)) {
            array_push($this->openAPINullablesSetToNull, 'room_name');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('room_name', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['room_name'] = $room_name;

        return $this;
    }

    /**
     * Gets unit_name_id
     *
     * @return string|null
     */
    public function getUnitNameId(): ?string
    {
        return $this->container['unit_name_id'];
    }

    /**
     * Sets unit_name_id
     *
     * @param string|null $unit_name_id Booking.com unit name id of `roomName`.
     *
     * @return $this
     */
    public function setUnitNameId(?string $unit_name_id): static
    {
        if (is_null($unit_name_id)) {
            array_push($this->openAPINullablesSetToNull, 'unit_name_id');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('unit_name_id', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['unit_name_id'] = $unit_name_id;

        return $this;
    }

    /**
     * Gets unit_type_id
     *
     * @return string|null
     */
    public function getUnitTypeId(): ?string
    {
        return $this->container['unit_type_id'];
    }

    /**
     * Sets unit_type_id
     *
     * @param string|null $unit_type_id Booking.com unit type id of the room.
     *
     * @return $this
     */
    public function setUnitTypeId(?string $unit_type_id): static
    {
        if (is_null($unit_type_id)) {
            array_push($this->openAPINullablesSetToNull, 'unit_type_id');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('unit_type_id', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['unit_type_id'] = $unit_type_id;

        return $this;
    }

    /**
     * Gets unit_type_name
     *
     * @return string|null
     */
    public function getUnitTypeName(): ?string
    {
        return $this->container['unit_type_name'];
    }

    /**
     * Sets unit_type_name
     *
     * @param string|null $unit_type_name unit_type_name
     *
     * @return $this
     */
    public function setUnitTypeName(?string $unit_type_name): static
    {
        if (is_null($unit_type_name)) {
            array_push($this->openAPINullablesSetToNull, 'unit_type_name');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('unit_type_name', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['unit_type_name'] = $unit_type_name;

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
     * @param int|null $bedrooms Bedrooms of the room on Booking.com.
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
     * Gets changed
     *
     * @return string[]|null
     */
    public function getChanged(): ?array
    {
        return $this->container['changed'];
    }

    /**
     * Sets changed
     *
     * @param string[]|null $changed PATCH only: what reached Booking.com. Empty when the room already had these values.
     *
     * @return $this
     */
    public function setChanged(?array $changed): static
    {
        if (is_null($changed)) {
            throw new InvalidArgumentException('non-nullable changed cannot be null');
        }
        $allowedValues = self::getChangedAllowableValues();
        if (array_diff($changed, $allowedValues)) {
            throw new InvalidArgumentException(
                sprintf(
                    "Invalid value for 'changed', must be one of '%s'",
                    implode("', '", $allowedValues)
                )
            );
        }
        $this->container['changed'] = $changed;

        return $this;
    }

    /**
     * Gets stored
     *
     * @return bool|null
     */
    public function getStored(): ?bool
    {
        return $this->container['stored'];
    }

    /**
     * Sets stored
     *
     * @param bool|null $stored Repull's stored copy of the room was updated, so `GET …/rooms` shows the new name.
     *
     * @return $this
     */
    public function setStored(?bool $stored): static
    {
        if (is_null($stored)) {
            throw new InvalidArgumentException('non-nullable stored cannot be null');
        }
        $this->container['stored'] = $stored;

        return $this;
    }

    /**
     * Gets previous
     *
     * @return object|null
     */
    public function getPrevious(): ?object
    {
        return $this->container['previous'];
    }

    /**
     * Sets previous
     *
     * @param object|null $previous PATCH only: the occupancy and bathrooms before the change.
     *
     * @return $this
     */
    public function setPrevious(?object $previous): static
    {
        if (is_null($previous)) {
            throw new InvalidArgumentException('non-nullable previous cannot be null');
        }
        $this->container['previous'] = $previous;

        return $this;
    }

    /**
     * Gets occupancy
     *
     * @return \Repull\Model\BookingRoomSettingsResponseOccupancy|null
     */
    public function getOccupancy(): ?\Repull\Model\BookingRoomSettingsResponseOccupancy
    {
        return $this->container['occupancy'];
    }

    /**
     * Sets occupancy
     *
     * @param \Repull\Model\BookingRoomSettingsResponseOccupancy|null $occupancy occupancy
     *
     * @return $this
     */
    public function setOccupancy(?\Repull\Model\BookingRoomSettingsResponseOccupancy $occupancy): static
    {
        if (is_null($occupancy)) {
            throw new InvalidArgumentException('non-nullable occupancy cannot be null');
        }
        $this->container['occupancy'] = $occupancy;

        return $this;
    }

    /**
     * Gets bathrooms
     *
     * @return \Repull\Model\BookingRoomSettingsResponseBathroomsInner[]|null
     */
    public function getBathrooms(): ?array
    {
        return $this->container['bathrooms'];
    }

    /**
     * Sets bathrooms
     *
     * @param \Repull\Model\BookingRoomSettingsResponseBathroomsInner[]|null $bathrooms bathrooms
     *
     * @return $this
     */
    public function setBathrooms(?array $bathrooms): static
    {
        if (is_null($bathrooms)) {
            throw new InvalidArgumentException('non-nullable bathrooms cannot be null');
        }
        $this->container['bathrooms'] = $bathrooms;

        return $this;
    }

    /**
     * Gets errors
     *
     * @return array<string,string>|null
     */
    public function getErrors(): ?array
    {
        return $this->container['errors'];
    }

    /**
     * Sets errors
     *
     * @param array<string,string>|null $errors PATCH only: a part Booking.com refused while another part landed, with Booking.com's reason.
     *
     * @return $this
     */
    public function setErrors(?array $errors): static
    {
        if (is_null($errors)) {
            array_push($this->openAPINullablesSetToNull, 'errors');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('errors', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['errors'] = $errors;

        return $this;
    }

    /**
     * Gets stored_on_listing_id
     *
     * @return string|null
     */
    public function getStoredOnListingId(): ?string
    {
        return $this->container['stored_on_listing_id'];
    }

    /**
     * Sets stored_on_listing_id
     *
     * @param string|null $stored_on_listing_id PATCH only: the listing that owns this room now stores the same values, so `POST /v1/listings/{id}/publish/booking` keeps them. Null when no listing in this workspace owns the room.
     *
     * @return $this
     */
    public function setStoredOnListingId(?string $stored_on_listing_id): static
    {
        if (is_null($stored_on_listing_id)) {
            array_push($this->openAPINullablesSetToNull, 'stored_on_listing_id');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('stored_on_listing_id', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['stored_on_listing_id'] = $stored_on_listing_id;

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


