<?php
/**
 * ExpediaCreatePropertyRequestProperty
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
 * ExpediaCreatePropertyRequestProperty Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class ExpediaCreatePropertyRequestProperty implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'ExpediaCreatePropertyRequest_property';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'check_in_out' => '\Repull\Model\ExpediaPropertyUpdateCheckInOut',
        'payment_methods' => '\Repull\Model\ExpediaPropertyUpdatePaymentMethods',
        'parking' => '\Repull\Model\ExpediaPropertyUpdateParking',
        'cancellation_policy' => '\Repull\Model\ExpediaPropertyUpdateCancellationPolicy',
        'regulatory' => '\Repull\Model\ExpediaPropertyUpdateRegulatoryInner[]',
        'name' => 'string',
        'property_type' => 'string',
        'address' => '\Repull\Model\ExpediaCreatePropertyRequestPropertyAllOfAddress',
        'currency' => 'string',
        'languages' => 'string[]',
        'legal_entity' => '\Repull\Model\ExpediaCreatePropertyRequestPropertyAllOfLegalEntity',
        'room_types' => '\Repull\Model\ExpediaRoomTypeInput[]',
        'photos' => '\Repull\Model\ExpediaCreatePropertyRequestPropertyAllOfPhotosInner[]',
        'tax' => '\Repull\Model\ExpediaCreatePropertyRequestPropertyAllOfTax',
        'close_inventory' => 'bool',
        'publish' => 'bool'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'check_in_out' => null,
        'payment_methods' => null,
        'parking' => null,
        'cancellation_policy' => null,
        'regulatory' => null,
        'name' => null,
        'property_type' => null,
        'address' => null,
        'currency' => null,
        'languages' => null,
        'legal_entity' => null,
        'room_types' => null,
        'photos' => null,
        'tax' => null,
        'close_inventory' => null,
        'publish' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'check_in_out' => false,
        'payment_methods' => false,
        'parking' => false,
        'cancellation_policy' => false,
        'regulatory' => false,
        'name' => false,
        'property_type' => false,
        'address' => false,
        'currency' => false,
        'languages' => false,
        'legal_entity' => false,
        'room_types' => false,
        'photos' => false,
        'tax' => false,
        'close_inventory' => false,
        'publish' => false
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
        'check_in_out' => 'checkInOut',
        'payment_methods' => 'paymentMethods',
        'parking' => 'parking',
        'cancellation_policy' => 'cancellationPolicy',
        'regulatory' => 'regulatory',
        'name' => 'name',
        'property_type' => 'propertyType',
        'address' => 'address',
        'currency' => 'currency',
        'languages' => 'languages',
        'legal_entity' => 'legalEntity',
        'room_types' => 'roomTypes',
        'photos' => 'photos',
        'tax' => 'tax',
        'close_inventory' => 'closeInventory',
        'publish' => 'publish'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'check_in_out' => 'setCheckInOut',
        'payment_methods' => 'setPaymentMethods',
        'parking' => 'setParking',
        'cancellation_policy' => 'setCancellationPolicy',
        'regulatory' => 'setRegulatory',
        'name' => 'setName',
        'property_type' => 'setPropertyType',
        'address' => 'setAddress',
        'currency' => 'setCurrency',
        'languages' => 'setLanguages',
        'legal_entity' => 'setLegalEntity',
        'room_types' => 'setRoomTypes',
        'photos' => 'setPhotos',
        'tax' => 'setTax',
        'close_inventory' => 'setCloseInventory',
        'publish' => 'setPublish'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'check_in_out' => 'getCheckInOut',
        'payment_methods' => 'getPaymentMethods',
        'parking' => 'getParking',
        'cancellation_policy' => 'getCancellationPolicy',
        'regulatory' => 'getRegulatory',
        'name' => 'getName',
        'property_type' => 'getPropertyType',
        'address' => 'getAddress',
        'currency' => 'getCurrency',
        'languages' => 'getLanguages',
        'legal_entity' => 'getLegalEntity',
        'room_types' => 'getRoomTypes',
        'photos' => 'getPhotos',
        'tax' => 'getTax',
        'close_inventory' => 'getCloseInventory',
        'publish' => 'getPublish'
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

    public const PROPERTY_TYPE_CONDO = 'condo';
    public const PROPERTY_TYPE_APARTMENT = 'apartment';
    public const PROPERTY_TYPE_HOTEL = 'hotel';
    public const PROPERTY_TYPE_APARTHOTEL = 'aparthotel';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getPropertyTypeAllowableValues()
    {
        return [
            self::PROPERTY_TYPE_CONDO,
            self::PROPERTY_TYPE_APARTMENT,
            self::PROPERTY_TYPE_HOTEL,
            self::PROPERTY_TYPE_APARTHOTEL,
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
        $this->setIfExists('check_in_out', $data ?? [], null);
        $this->setIfExists('payment_methods', $data ?? [], null);
        $this->setIfExists('parking', $data ?? [], null);
        $this->setIfExists('cancellation_policy', $data ?? [], null);
        $this->setIfExists('regulatory', $data ?? [], null);
        $this->setIfExists('name', $data ?? [], null);
        $this->setIfExists('property_type', $data ?? [], 'condo');
        $this->setIfExists('address', $data ?? [], null);
        $this->setIfExists('currency', $data ?? [], null);
        $this->setIfExists('languages', $data ?? [], ["ENGLISH"]);
        $this->setIfExists('legal_entity', $data ?? [], null);
        $this->setIfExists('room_types', $data ?? [], null);
        $this->setIfExists('photos', $data ?? [], null);
        $this->setIfExists('tax', $data ?? [], null);
        $this->setIfExists('close_inventory', $data ?? [], true);
        $this->setIfExists('publish', $data ?? [], true);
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
        $allowedValues = self::getPropertyTypeAllowableValues();
        if (!is_null($this->container['property_type']) && !in_array($this->container['property_type'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'property_type', must be one of '%s'",
                $this->container['property_type'],
                implode("', '", $allowedValues)
            );
        }

        if ($this->container['address'] === null) {
            $invalidProperties[] = "'address' can't be null";
        }
        if ($this->container['currency'] === null) {
            $invalidProperties[] = "'currency' can't be null";
        }
        if ($this->container['legal_entity'] === null) {
            $invalidProperties[] = "'legal_entity' can't be null";
        }
        if ($this->container['room_types'] === null) {
            $invalidProperties[] = "'room_types' can't be null";
        }
        if ((count($this->container['room_types']) < 1)) {
            $invalidProperties[] = "invalid value for 'room_types', number of items must be greater than or equal to 1.";
        }

        if ($this->container['tax'] === null) {
            $invalidProperties[] = "'tax' can't be null";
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
     * Gets check_in_out
     *
     * @return \Repull\Model\ExpediaPropertyUpdateCheckInOut|null
     */
    public function getCheckInOut(): ?\Repull\Model\ExpediaPropertyUpdateCheckInOut
    {
        return $this->container['check_in_out'];
    }

    /**
     * Sets check_in_out
     *
     * @param \Repull\Model\ExpediaPropertyUpdateCheckInOut|null $check_in_out check_in_out
     *
     * @return $this
     */
    public function setCheckInOut(?\Repull\Model\ExpediaPropertyUpdateCheckInOut $check_in_out): static
    {
        if (is_null($check_in_out)) {
            throw new InvalidArgumentException('non-nullable check_in_out cannot be null');
        }
        $this->container['check_in_out'] = $check_in_out;

        return $this;
    }

    /**
     * Gets payment_methods
     *
     * @return \Repull\Model\ExpediaPropertyUpdatePaymentMethods|null
     */
    public function getPaymentMethods(): ?\Repull\Model\ExpediaPropertyUpdatePaymentMethods
    {
        return $this->container['payment_methods'];
    }

    /**
     * Sets payment_methods
     *
     * @param \Repull\Model\ExpediaPropertyUpdatePaymentMethods|null $payment_methods payment_methods
     *
     * @return $this
     */
    public function setPaymentMethods(?\Repull\Model\ExpediaPropertyUpdatePaymentMethods $payment_methods): static
    {
        if (is_null($payment_methods)) {
            throw new InvalidArgumentException('non-nullable payment_methods cannot be null');
        }
        $this->container['payment_methods'] = $payment_methods;

        return $this;
    }

    /**
     * Gets parking
     *
     * @return \Repull\Model\ExpediaPropertyUpdateParking|null
     */
    public function getParking(): ?\Repull\Model\ExpediaPropertyUpdateParking
    {
        return $this->container['parking'];
    }

    /**
     * Sets parking
     *
     * @param \Repull\Model\ExpediaPropertyUpdateParking|null $parking parking
     *
     * @return $this
     */
    public function setParking(?\Repull\Model\ExpediaPropertyUpdateParking $parking): static
    {
        if (is_null($parking)) {
            throw new InvalidArgumentException('non-nullable parking cannot be null');
        }
        $this->container['parking'] = $parking;

        return $this;
    }

    /**
     * Gets cancellation_policy
     *
     * @return \Repull\Model\ExpediaPropertyUpdateCancellationPolicy|null
     */
    public function getCancellationPolicy(): ?\Repull\Model\ExpediaPropertyUpdateCancellationPolicy
    {
        return $this->container['cancellation_policy'];
    }

    /**
     * Sets cancellation_policy
     *
     * @param \Repull\Model\ExpediaPropertyUpdateCancellationPolicy|null $cancellation_policy cancellation_policy
     *
     * @return $this
     */
    public function setCancellationPolicy(?\Repull\Model\ExpediaPropertyUpdateCancellationPolicy $cancellation_policy): static
    {
        if (is_null($cancellation_policy)) {
            throw new InvalidArgumentException('non-nullable cancellation_policy cannot be null');
        }
        $this->container['cancellation_policy'] = $cancellation_policy;

        return $this;
    }

    /**
     * Gets regulatory
     *
     * @return \Repull\Model\ExpediaPropertyUpdateRegulatoryInner[]|null
     */
    public function getRegulatory(): ?array
    {
        return $this->container['regulatory'];
    }

    /**
     * Sets regulatory
     *
     * @param \Repull\Model\ExpediaPropertyUpdateRegulatoryInner[]|null $regulatory Local registration and licence fields, as Partner Central names them for the property's jurisdiction (e.g. `registration_number.VACATION_RENTAL.REGISTRATION_NUMBER.ROOM_ID#{roomTypeId}`). `{roomTypeId}` is replaced per room type.
     *
     * @return $this
     */
    public function setRegulatory(?array $regulatory): static
    {
        if (is_null($regulatory)) {
            throw new InvalidArgumentException('non-nullable regulatory cannot be null');
        }
        $this->container['regulatory'] = $regulatory;

        return $this;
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
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['property_type'] = $property_type;

        return $this;
    }

    /**
     * Gets address
     *
     * @return \Repull\Model\ExpediaCreatePropertyRequestPropertyAllOfAddress
     */
    public function getAddress(): \Repull\Model\ExpediaCreatePropertyRequestPropertyAllOfAddress
    {
        return $this->container['address'];
    }

    /**
     * Sets address
     *
     * @param \Repull\Model\ExpediaCreatePropertyRequestPropertyAllOfAddress $address address
     *
     * @return $this
     */
    public function setAddress(\Repull\Model\ExpediaCreatePropertyRequestPropertyAllOfAddress $address): static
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
     * @return string
     */
    public function getCurrency(): string
    {
        return $this->container['currency'];
    }

    /**
     * Sets currency
     *
     * @param string $currency currency
     *
     * @return $this
     */
    public function setCurrency(string $currency): static
    {
        if (is_null($currency)) {
            throw new InvalidArgumentException('non-nullable currency cannot be null');
        }
        $this->container['currency'] = $currency;

        return $this;
    }

    /**
     * Gets languages
     *
     * @return string[]|null
     */
    public function getLanguages(): ?array
    {
        return $this->container['languages'];
    }

    /**
     * Sets languages
     *
     * @param string[]|null $languages languages
     *
     * @return $this
     */
    public function setLanguages(?array $languages): static
    {
        if (is_null($languages)) {
            throw new InvalidArgumentException('non-nullable languages cannot be null');
        }
        $this->container['languages'] = $languages;

        return $this;
    }

    /**
     * Gets legal_entity
     *
     * @return \Repull\Model\ExpediaCreatePropertyRequestPropertyAllOfLegalEntity
     */
    public function getLegalEntity(): \Repull\Model\ExpediaCreatePropertyRequestPropertyAllOfLegalEntity
    {
        return $this->container['legal_entity'];
    }

    /**
     * Sets legal_entity
     *
     * @param \Repull\Model\ExpediaCreatePropertyRequestPropertyAllOfLegalEntity $legal_entity legal_entity
     *
     * @return $this
     */
    public function setLegalEntity(\Repull\Model\ExpediaCreatePropertyRequestPropertyAllOfLegalEntity $legal_entity): static
    {
        if (is_null($legal_entity)) {
            throw new InvalidArgumentException('non-nullable legal_entity cannot be null');
        }
        $this->container['legal_entity'] = $legal_entity;

        return $this;
    }

    /**
     * Gets room_types
     *
     * @return \Repull\Model\ExpediaRoomTypeInput[]
     */
    public function getRoomTypes(): array
    {
        return $this->container['room_types'];
    }

    /**
     * Sets room_types
     *
     * @param \Repull\Model\ExpediaRoomTypeInput[] $room_types Units across all room types must total 2 or more.
     *
     * @return $this
     */
    public function setRoomTypes(array $room_types): static
    {
        if (is_null($room_types)) {
            throw new InvalidArgumentException('non-nullable room_types cannot be null');
        }


        if ((count($room_types) < 1)) {
            throw new InvalidArgumentException('invalid length for $room_types when calling ExpediaCreatePropertyRequestProperty., number of items must be greater than or equal to 1.');
        }
        $this->container['room_types'] = $room_types;

        return $this;
    }

    /**
     * Gets photos
     *
     * @return \Repull\Model\ExpediaCreatePropertyRequestPropertyAllOfPhotosInner[]|null
     */
    public function getPhotos(): ?array
    {
        return $this->container['photos'];
    }

    /**
     * Sets photos
     *
     * @param \Repull\Model\ExpediaCreatePropertyRequestPropertyAllOfPhotosInner[]|null $photos photos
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
     * Gets tax
     *
     * @return \Repull\Model\ExpediaCreatePropertyRequestPropertyAllOfTax
     */
    public function getTax(): \Repull\Model\ExpediaCreatePropertyRequestPropertyAllOfTax
    {
        return $this->container['tax'];
    }

    /**
     * Sets tax
     *
     * @param \Repull\Model\ExpediaCreatePropertyRequestPropertyAllOfTax $tax tax
     *
     * @return $this
     */
    public function setTax(\Repull\Model\ExpediaCreatePropertyRequestPropertyAllOfTax $tax): static
    {
        if (is_null($tax)) {
            throw new InvalidArgumentException('non-nullable tax cannot be null');
        }
        $this->container['tax'] = $tax;

        return $this;
    }

    /**
     * Gets close_inventory
     *
     * @return bool|null
     */
    public function getCloseInventory(): ?bool
    {
        return $this->container['close_inventory'];
    }

    /**
     * Sets close_inventory
     *
     * @param bool|null $close_inventory Keep every night closed until sync is turned on, so nothing sells before the units are mapped.
     *
     * @return $this
     */
    public function setCloseInventory(?bool $close_inventory): static
    {
        if (is_null($close_inventory)) {
            throw new InvalidArgumentException('non-nullable close_inventory cannot be null');
        }
        $this->container['close_inventory'] = $close_inventory;

        return $this;
    }

    /**
     * Gets publish
     *
     * @return bool|null
     */
    public function getPublish(): ?bool
    {
        return $this->container['publish'];
    }

    /**
     * Sets publish
     *
     * @param bool|null $publish Submit for Expedia's review when done.
     *
     * @return $this
     */
    public function setPublish(?bool $publish): static
    {
        if (is_null($publish)) {
            throw new InvalidArgumentException('non-nullable publish cannot be null');
        }
        $this->container['publish'] = $publish;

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


