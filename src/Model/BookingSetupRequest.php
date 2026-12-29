<?php
/**
 * BookingSetupRequest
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
 * BookingSetupRequest Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class BookingSetupRequest implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'booking_setup_request';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'action' => 'string',
        'listing_id' => 'int',
        'property_id' => 'string',
        'room_id' => 'int',
        'legal_entity_id' => 'int',
        'legal_entity' => '\Repull\Model\BookingSetupRequestLegalEntity',
        'name' => 'string',
        'property_category' => 'int',
        'occupancy' => '\Repull\Model\BookingSetupRequestOccupancy',
        'rooms' => 'array<string,mixed>[]',
        'advance_booking' => '\Repull\Model\BookingSetupRequestAdvanceBooking',
        'pricing_type' => 'string',
        'max_occupancy' => 'int',
        'accepted_payment_types' => 'int[]',
        'currency' => 'string',
        'copy_fees' => 'bool',
        'leid' => 'int',
        'contacts' => 'array<string,mixed>[]'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'action' => null,
        'listing_id' => null,
        'property_id' => null,
        'room_id' => null,
        'legal_entity_id' => null,
        'legal_entity' => null,
        'name' => null,
        'property_category' => null,
        'occupancy' => null,
        'rooms' => null,
        'advance_booking' => null,
        'pricing_type' => null,
        'max_occupancy' => null,
        'accepted_payment_types' => null,
        'currency' => null,
        'copy_fees' => null,
        'leid' => null,
        'contacts' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'action' => false,
        'listing_id' => false,
        'property_id' => false,
        'room_id' => false,
        'legal_entity_id' => false,
        'legal_entity' => false,
        'name' => false,
        'property_category' => false,
        'occupancy' => false,
        'rooms' => false,
        'advance_booking' => false,
        'pricing_type' => false,
        'max_occupancy' => false,
        'accepted_payment_types' => false,
        'currency' => false,
        'copy_fees' => false,
        'leid' => false,
        'contacts' => false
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
        'action' => 'action',
        'listing_id' => 'listing_id',
        'property_id' => 'property_id',
        'room_id' => 'room_id',
        'legal_entity_id' => 'legal_entity_id',
        'legal_entity' => 'legal_entity',
        'name' => 'name',
        'property_category' => 'property_category',
        'occupancy' => 'occupancy',
        'rooms' => 'rooms',
        'advance_booking' => 'advance_booking',
        'pricing_type' => 'pricing_type',
        'max_occupancy' => 'max_occupancy',
        'accepted_payment_types' => 'accepted_payment_types',
        'currency' => 'currency',
        'copy_fees' => 'copy_fees',
        'leid' => 'leid',
        'contacts' => 'contacts'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'action' => 'setAction',
        'listing_id' => 'setListingId',
        'property_id' => 'setPropertyId',
        'room_id' => 'setRoomId',
        'legal_entity_id' => 'setLegalEntityId',
        'legal_entity' => 'setLegalEntity',
        'name' => 'setName',
        'property_category' => 'setPropertyCategory',
        'occupancy' => 'setOccupancy',
        'rooms' => 'setRooms',
        'advance_booking' => 'setAdvanceBooking',
        'pricing_type' => 'setPricingType',
        'max_occupancy' => 'setMaxOccupancy',
        'accepted_payment_types' => 'setAcceptedPaymentTypes',
        'currency' => 'setCurrency',
        'copy_fees' => 'setCopyFees',
        'leid' => 'setLeid',
        'contacts' => 'setContacts'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'action' => 'getAction',
        'listing_id' => 'getListingId',
        'property_id' => 'getPropertyId',
        'room_id' => 'getRoomId',
        'legal_entity_id' => 'getLegalEntityId',
        'legal_entity' => 'getLegalEntity',
        'name' => 'getName',
        'property_category' => 'getPropertyCategory',
        'occupancy' => 'getOccupancy',
        'rooms' => 'getRooms',
        'advance_booking' => 'getAdvanceBooking',
        'pricing_type' => 'getPricingType',
        'max_occupancy' => 'getMaxOccupancy',
        'accepted_payment_types' => 'getAcceptedPaymentTypes',
        'currency' => 'getCurrency',
        'copy_fees' => 'getCopyFees',
        'leid' => 'getLeid',
        'contacts' => 'getContacts'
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

    public const ACTION_CREATE_PROPERTY = 'create-property';
    public const ACTION_ADD_ROOM = 'add-room';
    public const ACTION_ADD_UNIT = 'add-unit';
    public const ACTION_ADVANCE = 'advance';
    public const ACTION_CREATE_LEGAL_ENTITY = 'create-legal-entity';
    public const ACTION_CHECK_LEGAL_STATUS = 'check-legal-status';
    public const ACTION_CHECK_READINESS = 'check-readiness';
    public const ACTION_OPEN_PROPERTY = 'open-property';
    public const ACTION_SET_CONTACTS = 'set-contacts';
    public const ACTION_SET_POLICIES = 'set-policies';
    public const PRICING_TYPE_STANDARD = 'standard';
    public const PRICING_TYPE_RLO = 'rlo';
    public const PRICING_TYPE_OBP = 'obp';
    public const PRICING_TYPE_LOS = 'los';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getActionAllowableValues()
    {
        return [
            self::ACTION_CREATE_PROPERTY,
            self::ACTION_ADD_ROOM,
            self::ACTION_ADD_UNIT,
            self::ACTION_ADVANCE,
            self::ACTION_CREATE_LEGAL_ENTITY,
            self::ACTION_CHECK_LEGAL_STATUS,
            self::ACTION_CHECK_READINESS,
            self::ACTION_OPEN_PROPERTY,
            self::ACTION_SET_CONTACTS,
            self::ACTION_SET_POLICIES,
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
        $this->setIfExists('action', $data ?? [], null);
        $this->setIfExists('listing_id', $data ?? [], null);
        $this->setIfExists('property_id', $data ?? [], null);
        $this->setIfExists('room_id', $data ?? [], null);
        $this->setIfExists('legal_entity_id', $data ?? [], null);
        $this->setIfExists('legal_entity', $data ?? [], null);
        $this->setIfExists('name', $data ?? [], null);
        $this->setIfExists('property_category', $data ?? [], null);
        $this->setIfExists('occupancy', $data ?? [], null);
        $this->setIfExists('rooms', $data ?? [], null);
        $this->setIfExists('advance_booking', $data ?? [], null);
        $this->setIfExists('pricing_type', $data ?? [], null);
        $this->setIfExists('max_occupancy', $data ?? [], null);
        $this->setIfExists('accepted_payment_types', $data ?? [], null);
        $this->setIfExists('currency', $data ?? [], null);
        $this->setIfExists('copy_fees', $data ?? [], null);
        $this->setIfExists('leid', $data ?? [], null);
        $this->setIfExists('contacts', $data ?? [], null);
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

        if ($this->container['action'] === null) {
            $invalidProperties[] = "'action' can't be null";
        }
        $allowedValues = self::getActionAllowableValues();
        if (!is_null($this->container['action']) && !in_array($this->container['action'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'action', must be one of '%s'",
                $this->container['action'],
                implode("', '", $allowedValues)
            );
        }

        if (!is_null($this->container['name']) && (mb_strlen($this->container['name']) > 255)) {
            $invalidProperties[] = "invalid value for 'name', the character length must be smaller than or equal to 255.";
        }

        if (!is_null($this->container['name']) && (mb_strlen($this->container['name']) < 3)) {
            $invalidProperties[] = "invalid value for 'name', the character length must be bigger than or equal to 3.";
        }

        $allowedValues = self::getPricingTypeAllowableValues();
        if (!is_null($this->container['pricing_type']) && !in_array($this->container['pricing_type'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'pricing_type', must be one of '%s'",
                $this->container['pricing_type'],
                implode("', '", $allowedValues)
            );
        }

        if (!is_null($this->container['currency']) && !preg_match("/^[A-Za-z]{3}$/", $this->container['currency'])) {
            $invalidProperties[] = "invalid value for 'currency', must be conform to the pattern /^[A-Za-z]{3}$/.";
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
     * Gets action
     *
     * @return string
     */
    public function getAction(): string
    {
        return $this->container['action'];
    }

    /**
     * Sets action
     *
     * @param string $action action
     *
     * @return $this
     */
    public function setAction(string $action): static
    {
        if (is_null($action)) {
            throw new InvalidArgumentException('non-nullable action cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['action'] = $action;

        return $this;
    }

    /**
     * Gets listing_id
     *
     * @return int|null
     */
    public function getListingId(): ?int
    {
        return $this->container['listing_id'];
    }

    /**
     * Sets listing_id
     *
     * @param int|null $listing_id Repull listing id — required for `create-property`, `add-room` and `add-unit`. NOT a Booking.com Hotel ID. `listingId` is accepted as an alias.
     *
     * @return $this
     */
    public function setListingId(?int $listing_id): static
    {
        if (is_null($listing_id)) {
            throw new InvalidArgumentException('non-nullable listing_id cannot be null');
        }
        $this->container['listing_id'] = $listing_id;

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
     * @param string|null $property_id Booking.com Hotel ID — required for `add-room`, `add-unit`, `advance`, and the readiness/open/contacts/policies actions.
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
     * Gets room_id
     *
     * @return int|null
     */
    public function getRoomId(): ?int
    {
        return $this->container['room_id'];
    }

    /**
     * Sets room_id
     *
     * @param int|null $room_id Booking.com room id — required for `add-unit`. `GET /v1/channels/booking/properties/{listingId}/rooms` lists them. `roomId` is accepted as an alias.
     *
     * @return $this
     */
    public function setRoomId(?int $room_id): static
    {
        if (is_null($room_id)) {
            throw new InvalidArgumentException('non-nullable room_id cannot be null');
        }
        $this->container['room_id'] = $room_id;

        return $this;
    }

    /**
     * Gets legal_entity_id
     *
     * @return int|null
     */
    public function getLegalEntityId(): ?int
    {
        return $this->container['legal_entity_id'];
    }

    /**
     * Sets legal_entity_id
     *
     * @param int|null $legal_entity_id Optional override for `create-property`. Omit it: the legal entity this workspace already uses is resolved automatically. An id that carries another workspace's properties is refused with `403 legal_entity_not_yours`. `legalEntityId` is accepted as an alias.
     *
     * @return $this
     */
    public function setLegalEntityId(?int $legal_entity_id): static
    {
        if (is_null($legal_entity_id)) {
            throw new InvalidArgumentException('non-nullable legal_entity_id cannot be null');
        }
        $this->container['legal_entity_id'] = $legal_entity_id;

        return $this;
    }

    /**
     * Gets legal_entity
     *
     * @return \Repull\Model\BookingSetupRequestLegalEntity|null
     */
    public function getLegalEntity(): ?\Repull\Model\BookingSetupRequestLegalEntity
    {
        return $this->container['legal_entity'];
    }

    /**
     * Sets legal_entity
     *
     * @param \Repull\Model\BookingSetupRequestLegalEntity|null $legal_entity legal_entity
     *
     * @return $this
     */
    public function setLegalEntity(?\Repull\Model\BookingSetupRequestLegalEntity $legal_entity): static
    {
        if (is_null($legal_entity)) {
            throw new InvalidArgumentException('non-nullable legal_entity cannot be null');
        }
        $this->container['legal_entity'] = $legal_entity;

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
     * @param string|null $name `create-property`: the property name guests see on Booking.com. Default: the listing's guest title. 3–255 characters, no emoji, none of `| < >`, not all capitals. Rename later with `PATCH /v1/channels/booking/properties/{id}`. `propertyName` is accepted as an alias.
     *
     * @return $this
     */
    public function setName(?string $name): static
    {
        if (is_null($name)) {
            throw new InvalidArgumentException('non-nullable name cannot be null');
        }
        if ((mb_strlen($name) > 255)) {
            throw new InvalidArgumentException('invalid length for $name when calling BookingSetupRequest., must be smaller than or equal to 255.');
        }
        if ((mb_strlen($name) < 3)) {
            throw new InvalidArgumentException('invalid length for $name when calling BookingSetupRequest., must be bigger than or equal to 3.');
        }

        $this->container['name'] = $name;

        return $this;
    }

    /**
     * Gets property_category
     *
     * @return int|null
     */
    public function getPropertyCategory(): ?int
    {
        return $this->container['property_category'];
    }

    /**
     * Sets property_category
     *
     * @param int|null $property_category `create-property`: Booking.com property category, e.g. 201 Apartment, 220 Holiday home, 213 Villa, 228 Chalet, 206 Resort. It decides the room's type (an Apartment property gets an Apartment room). Default: the category of the Booking.com property this listing is already on, else the listing's property type. `propertyCategory` is accepted as an alias.
     *
     * @return $this
     */
    public function setPropertyCategory(?int $property_category): static
    {
        if (is_null($property_category)) {
            throw new InvalidArgumentException('non-nullable property_category cannot be null');
        }
        $this->container['property_category'] = $property_category;

        return $this;
    }

    /**
     * Gets occupancy
     *
     * @return \Repull\Model\BookingSetupRequestOccupancy|null
     */
    public function getOccupancy(): ?\Repull\Model\BookingSetupRequestOccupancy
    {
        return $this->container['occupancy'];
    }

    /**
     * Sets occupancy
     *
     * @param \Repull\Model\BookingSetupRequestOccupancy|null $occupancy occupancy
     *
     * @return $this
     */
    public function setOccupancy(?\Repull\Model\BookingSetupRequestOccupancy $occupancy): static
    {
        if (is_null($occupancy)) {
            throw new InvalidArgumentException('non-nullable occupancy cannot be null');
        }
        $this->container['occupancy'] = $occupancy;

        return $this;
    }

    /**
     * Gets rooms
     *
     * @return array<string,mixed>[]|null
     */
    public function getRooms(): ?array
    {
        return $this->container['rooms'];
    }

    /**
     * Sets rooms
     *
     * @param array<string,mixed>[]|null $rooms `create-property`: the listing's rooms and the beds in each — what the Booking.com room's bedrooms and beds are built from. Saved on the listing first; same shape as `PUT /v1/listings/{id}/content` `rooms` (a full replacement).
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
     * Gets advance_booking
     *
     * @return \Repull\Model\BookingSetupRequestAdvanceBooking|null
     */
    public function getAdvanceBooking(): ?\Repull\Model\BookingSetupRequestAdvanceBooking
    {
        return $this->container['advance_booking'];
    }

    /**
     * Sets advance_booking
     *
     * @param \Repull\Model\BookingSetupRequestAdvanceBooking|null $advance_booking advance_booking
     *
     * @return $this
     */
    public function setAdvanceBooking(?\Repull\Model\BookingSetupRequestAdvanceBooking $advance_booking): static
    {
        if (is_null($advance_booking)) {
            throw new InvalidArgumentException('non-nullable advance_booking cannot be null');
        }
        $this->container['advance_booking'] = $advance_booking;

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
     * @param string|null $pricing_type `create-property`: pricing type of the first room-rate, set as it is created (no price exists yet, so nothing is lost). `rlo` = one price with occupancy offsets, for up to `max_occupancy` (default: the room's max adults). `obp` and `los` only where Booking.com has enabled them for the property. Default: Booking.com's (`standard`). Change it later with `PATCH /v1/listings/{id}/rate-plans/{ratePlanId}` `pricingType` (which removes that rate's prices). `pricingType` is accepted as an alias.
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
     * @param int|null $max_occupancy `create-property` with `pricing_type: \"rlo\"` only. `maxOccupancy` is accepted as an alias.
     *
     * @return $this
     */
    public function setMaxOccupancy(?int $max_occupancy): static
    {
        if (is_null($max_occupancy)) {
            throw new InvalidArgumentException('non-nullable max_occupancy cannot be null');
        }
        $this->container['max_occupancy'] = $max_occupancy;

        return $this;
    }

    /**
     * Gets accepted_payment_types
     *
     * @return int[]|null
     */
    public function getAcceptedPaymentTypes(): ?array
    {
        return $this->container['accepted_payment_types'];
    }

    /**
     * Sets accepted_payment_types
     *
     * @param int[]|null $accepted_payment_types `create-property`: the payment methods the property accepts, as Booking.com payment type codes (developers.booking.com, \"Booking.com payment type codes\"); written to the property's settings (`accepted_payment_types`). The same block can be changed later with `POST /v1/channels/booking/content` `type: \"settings\"`. **Payments by Booking.com itself cannot be switched off through any Booking.com API** — only in the Extranet or by your Booking.com account manager. `acceptedPaymentTypes` is accepted as an alias.
     *
     * @return $this
     */
    public function setAcceptedPaymentTypes(?array $accepted_payment_types): static
    {
        if (is_null($accepted_payment_types)) {
            throw new InvalidArgumentException('non-nullable accepted_payment_types cannot be null');
        }
        $this->container['accepted_payment_types'] = $accepted_payment_types;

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
     * @param string|null $currency `create-property` only. The currency the Booking.com property runs in (ISO 4217, e.g. `EUR`). Default: the listing's currency — never chosen for you. Booking.com allows only its listed currencies for the property's country (one, or two in its dual-currency countries, e.g. Tunisia: EUR or TND) and the currency can't be changed after the property is created, so it is checked before anything is created: one Booking.com doesn't allow is refused with `422 currency_not_allowed` naming the ones it does (`valid_values`). When it differs from the listing's currency, prices reach Booking.com only once FX conversion is on for this listing (`PUT /v1/listings/{id}/markups` with `fx`); see `nextSteps`.
     *
     * @return $this
     */
    public function setCurrency(?string $currency): static
    {
        if (is_null($currency)) {
            throw new InvalidArgumentException('non-nullable currency cannot be null');
        }

        if ((!preg_match("/^[A-Za-z]{3}$/", ObjectSerializer::toString($currency)))) {
            throw new InvalidArgumentException("invalid value for \$currency when calling BookingSetupRequest., must conform to the pattern /^[A-Za-z]{3}$/.");
        }

        $this->container['currency'] = $currency;

        return $this;
    }

    /**
     * Gets copy_fees
     *
     * @return bool|null
     */
    public function getCopyFees(): ?bool
    {
        return $this->container['copy_fees'];
    }

    /**
     * Sets copy_fees
     *
     * @param bool|null $copy_fees `create-property` only. `false` creates the property without copying the listing's fees (cleaning fee, pet fee) as Booking.com charges, now or on later publishes; set them with `PUT /v1/channels/booking/charges`. Default `true`. `copyFees` is accepted as an alias.
     *
     * @return $this
     */
    public function setCopyFees(?bool $copy_fees): static
    {
        if (is_null($copy_fees)) {
            throw new InvalidArgumentException('non-nullable copy_fees cannot be null');
        }
        $this->container['copy_fees'] = $copy_fees;

        return $this;
    }

    /**
     * Gets leid
     *
     * @return int|null
     */
    public function getLeid(): ?int
    {
        return $this->container['leid'];
    }

    /**
     * Sets leid
     *
     * @param int|null $leid Legal entity id — required for `check-legal-status`. Only this workspace's own legal entities answer; any other id is `404`.
     *
     * @return $this
     */
    public function setLeid(?int $leid): static
    {
        if (is_null($leid)) {
            throw new InvalidArgumentException('non-nullable leid cannot be null');
        }
        $this->container['leid'] = $leid;

        return $this;
    }

    /**
     * Gets contacts
     *
     * @return array<string,mixed>[]|null
     */
    public function getContacts(): ?array
    {
        return $this->container['contacts'];
    }

    /**
     * Sets contacts
     *
     * @param array<string,mixed>[]|null $contacts Contacts payload for `set-contacts`.
     *
     * @return $this
     */
    public function setContacts(?array $contacts): static
    {
        if (is_null($contacts)) {
            throw new InvalidArgumentException('non-nullable contacts cannot be null');
        }
        $this->container['contacts'] = $contacts;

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


