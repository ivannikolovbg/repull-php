<?php
/**
 * CreateAirbnbListingRoomRequest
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
 * CreateAirbnbListingRoomRequest Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class CreateAirbnbListingRoomRequest implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'create_airbnb_listing_room_request';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'room_number' => 'int',
        'room_type' => 'string',
        'beds' => '\Repull\Model\UpdateAirbnbListingRoomRequestBedsInner[]',
        'room_amenities' => '\Repull\Model\UpdateAirbnbListingRoomRequestRoomAmenitiesInner[]',
        'is_private' => 'bool',
        'metadata' => 'array<string,mixed>',
        'listing_id' => 'mixed'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'room_number' => null,
        'room_type' => null,
        'beds' => null,
        'room_amenities' => null,
        'is_private' => null,
        'metadata' => null,
        'listing_id' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'room_number' => false,
        'room_type' => false,
        'beds' => false,
        'room_amenities' => false,
        'is_private' => false,
        'metadata' => false,
        'listing_id' => true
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
        'room_number' => 'room_number',
        'room_type' => 'room_type',
        'beds' => 'beds',
        'room_amenities' => 'room_amenities',
        'is_private' => 'is_private',
        'metadata' => 'metadata',
        'listing_id' => 'listing_id'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'room_number' => 'setRoomNumber',
        'room_type' => 'setRoomType',
        'beds' => 'setBeds',
        'room_amenities' => 'setRoomAmenities',
        'is_private' => 'setIsPrivate',
        'metadata' => 'setMetadata',
        'listing_id' => 'setListingId'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'room_number' => 'getRoomNumber',
        'room_type' => 'getRoomType',
        'beds' => 'getBeds',
        'room_amenities' => 'getRoomAmenities',
        'is_private' => 'getIsPrivate',
        'metadata' => 'getMetadata',
        'listing_id' => 'getListingId'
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

    public const ROOM_TYPE_BEDROOM = 'bedroom';
    public const ROOM_TYPE_FULL_BATHROOM = 'full_bathroom';
    public const ROOM_TYPE_HALF_BATHROOM = 'half_bathroom';
    public const ROOM_TYPE_LIVING_ROOM = 'living_room';
    public const ROOM_TYPE_KITCHEN = 'kitchen';
    public const ROOM_TYPE_KITCHENETTE = 'kitchenette';
    public const ROOM_TYPE_EXTERIOR = 'exterior';
    public const ROOM_TYPE_DINING_ROOM = 'dining_room';
    public const ROOM_TYPE_LAUNDRY_ROOM = 'laundry_room';
    public const ROOM_TYPE_BALCONY = 'balcony';
    public const ROOM_TYPE_POOL = 'pool';
    public const ROOM_TYPE_PATIO = 'patio';
    public const ROOM_TYPE_BACKYARD = 'backyard';
    public const ROOM_TYPE_GYM = 'gym';
    public const ROOM_TYPE_HOT_TUB = 'hot_tub';
    public const ROOM_TYPE_COMMON_SPACES = 'common_spaces';
    public const ROOM_TYPE_WORKSPACE = 'workspace';
    public const ROOM_TYPE_GARAGE = 'garage';
    public const ROOM_TYPE_STUDIO = 'studio';
    public const ROOM_TYPE_TERRACE = 'terrace';
    public const ROOM_TYPE_GAME_ROOM = 'game_room';
    public const ROOM_TYPE_ROOFTOP = 'rooftop';
    public const ROOM_TYPE_OFFICE = 'office';
    public const ROOM_TYPE_PORCH = 'porch';
    public const ROOM_TYPE_DECK = 'deck';
    public const ROOM_TYPE_COURTYARD = 'courtyard';
    public const ROOM_TYPE_GARDEN = 'garden';
    public const ROOM_TYPE_EVENT_ROOM = 'event_room';
    public const ROOM_TYPE_CHILDRENS_PLAYROOM = 'childrens_playroom';
    public const ROOM_TYPE_MOVIE_THEATER = 'movie_theater';
    public const ROOM_TYPE_FRONT_YARD = 'front_yard';
    public const ROOM_TYPE_SUNROOM = 'sunroom';
    public const ROOM_TYPE_THEME_ROOM = 'theme_room';
    public const ROOM_TYPE_LIBRARY = 'library';
    public const ROOM_TYPE_WINE_CELLAR = 'wine_cellar';
    public const ROOM_TYPE_WORKSHOP = 'workshop';
    public const ROOM_TYPE_MUSIC_STUDIO = 'music_studio';
    public const ROOM_TYPE_PHOTOGRAPHY_STUDIO = 'photography_studio';
    public const ROOM_TYPE_BOWLING_ALLEY = 'bowling_alley';
    public const ROOM_TYPE_BATHROOM = 'bathroom';
    public const ROOM_TYPE_FAMILY_ROOM = 'family_room';
    public const ROOM_TYPE_ENTRANCE_TO_HOME = 'entrance_to_home';
    public const ROOM_TYPE_RECREATION_AREA = 'recreation_area';
    public const ROOM_TYPE_OUTDOOR_SPACE = 'outdoor_space';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getRoomTypeAllowableValues()
    {
        return [
            self::ROOM_TYPE_BEDROOM,
            self::ROOM_TYPE_FULL_BATHROOM,
            self::ROOM_TYPE_HALF_BATHROOM,
            self::ROOM_TYPE_LIVING_ROOM,
            self::ROOM_TYPE_KITCHEN,
            self::ROOM_TYPE_KITCHENETTE,
            self::ROOM_TYPE_EXTERIOR,
            self::ROOM_TYPE_DINING_ROOM,
            self::ROOM_TYPE_LAUNDRY_ROOM,
            self::ROOM_TYPE_BALCONY,
            self::ROOM_TYPE_POOL,
            self::ROOM_TYPE_PATIO,
            self::ROOM_TYPE_BACKYARD,
            self::ROOM_TYPE_GYM,
            self::ROOM_TYPE_HOT_TUB,
            self::ROOM_TYPE_COMMON_SPACES,
            self::ROOM_TYPE_WORKSPACE,
            self::ROOM_TYPE_GARAGE,
            self::ROOM_TYPE_STUDIO,
            self::ROOM_TYPE_TERRACE,
            self::ROOM_TYPE_GAME_ROOM,
            self::ROOM_TYPE_ROOFTOP,
            self::ROOM_TYPE_OFFICE,
            self::ROOM_TYPE_PORCH,
            self::ROOM_TYPE_DECK,
            self::ROOM_TYPE_COURTYARD,
            self::ROOM_TYPE_GARDEN,
            self::ROOM_TYPE_EVENT_ROOM,
            self::ROOM_TYPE_CHILDRENS_PLAYROOM,
            self::ROOM_TYPE_MOVIE_THEATER,
            self::ROOM_TYPE_FRONT_YARD,
            self::ROOM_TYPE_SUNROOM,
            self::ROOM_TYPE_THEME_ROOM,
            self::ROOM_TYPE_LIBRARY,
            self::ROOM_TYPE_WINE_CELLAR,
            self::ROOM_TYPE_WORKSHOP,
            self::ROOM_TYPE_MUSIC_STUDIO,
            self::ROOM_TYPE_PHOTOGRAPHY_STUDIO,
            self::ROOM_TYPE_BOWLING_ALLEY,
            self::ROOM_TYPE_BATHROOM,
            self::ROOM_TYPE_FAMILY_ROOM,
            self::ROOM_TYPE_ENTRANCE_TO_HOME,
            self::ROOM_TYPE_RECREATION_AREA,
            self::ROOM_TYPE_OUTDOOR_SPACE,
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
        $this->setIfExists('room_number', $data ?? [], null);
        $this->setIfExists('room_type', $data ?? [], null);
        $this->setIfExists('beds', $data ?? [], null);
        $this->setIfExists('room_amenities', $data ?? [], null);
        $this->setIfExists('is_private', $data ?? [], null);
        $this->setIfExists('metadata', $data ?? [], null);
        $this->setIfExists('listing_id', $data ?? [], null);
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

        if ($this->container['room_number'] === null) {
            $invalidProperties[] = "'room_number' can't be null";
        }
        if (($this->container['room_number'] < 1)) {
            $invalidProperties[] = "invalid value for 'room_number', must be bigger than or equal to 1.";
        }

        if ($this->container['room_type'] === null) {
            $invalidProperties[] = "'room_type' can't be null";
        }
        $allowedValues = self::getRoomTypeAllowableValues();
        if (!is_null($this->container['room_type']) && !in_array($this->container['room_type'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'room_type', must be one of '%s'",
                $this->container['room_type'],
                implode("', '", $allowedValues)
            );
        }

        if (!is_null($this->container['beds']) && (count($this->container['beds']) > 20)) {
            $invalidProperties[] = "invalid value for 'beds', number of items must be less than or equal to 20.";
        }

        if (!is_null($this->container['room_amenities']) && (count($this->container['room_amenities']) > 50)) {
            $invalidProperties[] = "invalid value for 'room_amenities', number of items must be less than or equal to 50.";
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
     * Gets room_number
     *
     * @return int
     */
    public function getRoomNumber(): int
    {
        return $this->container['room_number'];
    }

    /**
     * Sets room_number
     *
     * @param int $room_number The room's position among the listing's rooms. Airbnb keys rooms of the same type by this number, so two bedrooms are 1 and 2.
     *
     * @return $this
     */
    public function setRoomNumber(int $room_number): static
    {
        if (is_null($room_number)) {
            throw new InvalidArgumentException('non-nullable room_number cannot be null');
        }

        if (($room_number < 1)) {
            throw new InvalidArgumentException('invalid value for $room_number when calling CreateAirbnbListingRoomRequest., must be bigger than or equal to 1.');
        }

        $this->container['room_number'] = $room_number;

        return $this;
    }

    /**
     * Gets room_type
     *
     * @return string
     */
    public function getRoomType(): string
    {
        return $this->container['room_type'];
    }

    /**
     * Sets room_type
     *
     * @param string $room_type Airbnb room type. Every type Airbnb returns on synced listings is accepted, e.g. `full_bathroom`, `half_bathroom`, `exterior`, `kitchenette`, `pool`.
     *
     * @return $this
     */
    public function setRoomType(string $room_type): static
    {
        if (is_null($room_type)) {
            throw new InvalidArgumentException('non-nullable room_type cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['room_type'] = $room_type;

        return $this;
    }

    /**
     * Gets beds
     *
     * @return \Repull\Model\UpdateAirbnbListingRoomRequestBedsInner[]|null
     */
    public function getBeds(): ?array
    {
        return $this->container['beds'];
    }

    /**
     * Sets beds
     *
     * @param \Repull\Model\UpdateAirbnbListingRoomRequestBedsInner[]|null $beds The room's whole sleeping arrangement. Replaces what is there — send every bed, not just the changed one.
     *
     * @return $this
     */
    public function setBeds(?array $beds): static
    {
        if (is_null($beds)) {
            throw new InvalidArgumentException('non-nullable beds cannot be null');
        }

        if ((count($beds) > 20)) {
            throw new InvalidArgumentException('invalid value for $beds when calling CreateAirbnbListingRoomRequest., number of items must be less than or equal to 20.');
        }
        $this->container['beds'] = $beds;

        return $this;
    }

    /**
     * Gets room_amenities
     *
     * @return \Repull\Model\UpdateAirbnbListingRoomRequestRoomAmenitiesInner[]|null
     */
    public function getRoomAmenities(): ?array
    {
        return $this->container['room_amenities'];
    }

    /**
     * Sets room_amenities
     *
     * @param \Repull\Model\UpdateAirbnbListingRoomRequestRoomAmenitiesInner[]|null $room_amenities Amenities attached to this room, not to the listing. Once Airbnb accepts them they are kept in Repull's copy and returned as `roomAmenities` on `GET …/rooms`.
     *
     * @return $this
     */
    public function setRoomAmenities(?array $room_amenities): static
    {
        if (is_null($room_amenities)) {
            throw new InvalidArgumentException('non-nullable room_amenities cannot be null');
        }

        if ((count($room_amenities) > 50)) {
            throw new InvalidArgumentException('invalid value for $room_amenities when calling CreateAirbnbListingRoomRequest., number of items must be less than or equal to 50.');
        }
        $this->container['room_amenities'] = $room_amenities;

        return $this;
    }

    /**
     * Gets is_private
     *
     * @return bool|null
     */
    public function getIsPrivate(): ?bool
    {
        return $this->container['is_private'];
    }

    /**
     * Sets is_private
     *
     * @param bool|null $is_private is_private
     *
     * @return $this
     */
    public function setIsPrivate(?bool $is_private): static
    {
        if (is_null($is_private)) {
            throw new InvalidArgumentException('non-nullable is_private cannot be null');
        }
        $this->container['is_private'] = $is_private;

        return $this;
    }

    /**
     * Gets metadata
     *
     * @return array<string,mixed>|null
     */
    public function getMetadata(): ?array
    {
        return $this->container['metadata'];
    }

    /**
     * Sets metadata
     *
     * @param array<string,mixed>|null $metadata metadata
     *
     * @return $this
     */
    public function setMetadata(?array $metadata): static
    {
        if (is_null($metadata)) {
            throw new InvalidArgumentException('non-nullable metadata cannot be null');
        }
        $this->container['metadata'] = $metadata;

        return $this;
    }

    /**
     * Gets listing_id
     *
     * @return mixed|null
     * @deprecated
     */
    public function getListingId(): mixed
    {
        return $this->container['listing_id'];
    }

    /**
     * Sets listing_id
     *
     * @param mixed|null $listing_id Accepted and ignored — the listing comes from the path.
     *
     * @return $this
     * @deprecated
     */
    public function setListingId(mixed $listing_id): static
    {
        if (is_null($listing_id)) {
            array_push($this->openAPINullablesSetToNull, 'listing_id');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('listing_id', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['listing_id'] = $listing_id;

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


