<?php
/**
 * PublishListingExpediaRequest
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
 * PublishListingExpediaRequest Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class PublishListingExpediaRequest implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'publish_listing_expedia_request';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'connection_id' => 'string',
        'property_id' => 'string',
        'room_type_id' => 'string',
        'units' => 'int',
        'dry_run' => 'bool',
        'legal_entity' => 'array<string,mixed>',
        'tax' => 'array<string,mixed>',
        'cancellation_policy' => '\Repull\Model\PublishListingExpediaRequestCancellationPolicy',
        'payment_methods' => 'array<string,mixed>',
        'publish' => 'bool',
        'unit_number' => 'string',
        'host_type' => 'string'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'connection_id' => null,
        'property_id' => null,
        'room_type_id' => null,
        'units' => null,
        'dry_run' => null,
        'legal_entity' => null,
        'tax' => null,
        'cancellation_policy' => null,
        'payment_methods' => null,
        'publish' => null,
        'unit_number' => null,
        'host_type' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'connection_id' => false,
        'property_id' => false,
        'room_type_id' => false,
        'units' => false,
        'dry_run' => false,
        'legal_entity' => false,
        'tax' => false,
        'cancellation_policy' => false,
        'payment_methods' => false,
        'publish' => false,
        'unit_number' => false,
        'host_type' => false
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
        'connection_id' => 'connectionId',
        'property_id' => 'propertyId',
        'room_type_id' => 'roomTypeId',
        'units' => 'units',
        'dry_run' => 'dryRun',
        'legal_entity' => 'legalEntity',
        'tax' => 'tax',
        'cancellation_policy' => 'cancellationPolicy',
        'payment_methods' => 'paymentMethods',
        'publish' => 'publish',
        'unit_number' => 'unitNumber',
        'host_type' => 'hostType'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'connection_id' => 'setConnectionId',
        'property_id' => 'setPropertyId',
        'room_type_id' => 'setRoomTypeId',
        'units' => 'setUnits',
        'dry_run' => 'setDryRun',
        'legal_entity' => 'setLegalEntity',
        'tax' => 'setTax',
        'cancellation_policy' => 'setCancellationPolicy',
        'payment_methods' => 'setPaymentMethods',
        'publish' => 'setPublish',
        'unit_number' => 'setUnitNumber',
        'host_type' => 'setHostType'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'connection_id' => 'getConnectionId',
        'property_id' => 'getPropertyId',
        'room_type_id' => 'getRoomTypeId',
        'units' => 'getUnits',
        'dry_run' => 'getDryRun',
        'legal_entity' => 'getLegalEntity',
        'tax' => 'getTax',
        'cancellation_policy' => 'getCancellationPolicy',
        'payment_methods' => 'getPaymentMethods',
        'publish' => 'getPublish',
        'unit_number' => 'getUnitNumber',
        'host_type' => 'getHostType'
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

    public const HOST_TYPE_PROFESSIONAL = 'professional';
    public const HOST_TYPE__PRIVATE = 'private';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getHostTypeAllowableValues()
    {
        return [
            self::HOST_TYPE_PROFESSIONAL,
            self::HOST_TYPE__PRIVATE,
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
        $this->setIfExists('connection_id', $data ?? [], null);
        $this->setIfExists('property_id', $data ?? [], null);
        $this->setIfExists('room_type_id', $data ?? [], null);
        $this->setIfExists('units', $data ?? [], null);
        $this->setIfExists('dry_run', $data ?? [], null);
        $this->setIfExists('legal_entity', $data ?? [], null);
        $this->setIfExists('tax', $data ?? [], null);
        $this->setIfExists('cancellation_policy', $data ?? [], null);
        $this->setIfExists('payment_methods', $data ?? [], null);
        $this->setIfExists('publish', $data ?? [], null);
        $this->setIfExists('unit_number', $data ?? [], null);
        $this->setIfExists('host_type', $data ?? [], null);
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

        if (!is_null($this->container['property_id']) && !preg_match("/^[0-9]+$/", $this->container['property_id'])) {
            $invalidProperties[] = "invalid value for 'property_id', must be conform to the pattern /^[0-9]+$/.";
        }

        if (!is_null($this->container['room_type_id']) && !preg_match("/^[0-9]+$/", $this->container['room_type_id'])) {
            $invalidProperties[] = "invalid value for 'room_type_id', must be conform to the pattern /^[0-9]+$/.";
        }

        if (!is_null($this->container['units']) && ($this->container['units'] < 1)) {
            $invalidProperties[] = "invalid value for 'units', must be bigger than or equal to 1.";
        }

        $allowedValues = self::getHostTypeAllowableValues();
        if (!is_null($this->container['host_type']) && !in_array($this->container['host_type'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'host_type', must be one of '%s'",
                $this->container['host_type'],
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
     * Gets connection_id
     *
     * @return string|null
     */
    public function getConnectionId(): ?string
    {
        return $this->container['connection_id'];
    }

    /**
     * Sets connection_id
     *
     * @param string|null $connection_id The Expedia connection (`expedia:<id>`, from `GET /v1/connect`). Needed only when the workspace has several.
     *
     * @return $this
     */
    public function setConnectionId(?string $connection_id): static
    {
        if (is_null($connection_id)) {
            throw new InvalidArgumentException('non-nullable connection_id cannot be null');
        }
        $this->container['connection_id'] = $connection_id;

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
     * @param string|null $property_id Existing Expedia property to fill. Omit to create a property.
     *
     * @return $this
     */
    public function setPropertyId(?string $property_id): static
    {
        if (is_null($property_id)) {
            throw new InvalidArgumentException('non-nullable property_id cannot be null');
        }

        if ((!preg_match("/^[0-9]+$/", ObjectSerializer::toString($property_id)))) {
            throw new InvalidArgumentException("invalid value for \$property_id when calling PublishListingExpediaRequest., must conform to the pattern /^[0-9]+$/.");
        }

        $this->container['property_id'] = $property_id;

        return $this;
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
     * @param string|null $room_type_id Existing room type to update (with `propertyId`). Omit to create one.
     *
     * @return $this
     */
    public function setRoomTypeId(?string $room_type_id): static
    {
        if (is_null($room_type_id)) {
            throw new InvalidArgumentException('non-nullable room_type_id cannot be null');
        }

        if ((!preg_match("/^[0-9]+$/", ObjectSerializer::toString($room_type_id)))) {
            throw new InvalidArgumentException("invalid value for \$room_type_id when calling PublishListingExpediaRequest., must conform to the pattern /^[0-9]+$/.");
        }

        $this->container['room_type_id'] = $room_type_id;

        return $this;
    }

    /**
     * Gets units
     *
     * @return int|null
     */
    public function getUnits(): ?int
    {
        return $this->container['units'];
    }

    /**
     * Sets units
     *
     * @param int|null $units Units the room type sells (the listing is one of them).
     *
     * @return $this
     */
    public function setUnits(?int $units): static
    {
        if (is_null($units)) {
            throw new InvalidArgumentException('non-nullable units cannot be null');
        }

        if (($units < 1)) {
            throw new InvalidArgumentException('invalid value for $units when calling PublishListingExpediaRequest., must be bigger than or equal to 1.');
        }

        $this->container['units'] = $units;

        return $this;
    }

    /**
     * Gets dry_run
     *
     * @return bool|null
     */
    public function getDryRun(): ?bool
    {
        return $this->container['dry_run'];
    }

    /**
     * Sets dry_run
     *
     * @param bool|null $dry_run Return the payloads and `missing` only; nothing is sent.
     *
     * @return $this
     */
    public function setDryRun(?bool $dry_run): static
    {
        if (is_null($dry_run)) {
            throw new InvalidArgumentException('non-nullable dry_run cannot be null');
        }
        $this->container['dry_run'] = $dry_run;

        return $this;
    }

    /**
     * Gets legal_entity
     *
     * @return array<string,mixed>|null
     */
    public function getLegalEntity(): ?array
    {
        return $this->container['legal_entity'];
    }

    /**
     * Sets legal_entity
     *
     * @param array<string,mixed>|null $legal_entity Creating a property: the legal entity Partner Central asks for.
     *
     * @return $this
     */
    public function setLegalEntity(?array $legal_entity): static
    {
        if (is_null($legal_entity)) {
            throw new InvalidArgumentException('non-nullable legal_entity cannot be null');
        }
        $this->container['legal_entity'] = $legal_entity;

        return $this;
    }

    /**
     * Gets tax
     *
     * @return array<string,mixed>|null
     */
    public function getTax(): ?array
    {
        return $this->container['tax'];
    }

    /**
     * Sets tax
     *
     * @param array<string,mixed>|null $tax Creating a property: its tax registration.
     *
     * @return $this
     */
    public function setTax(?array $tax): static
    {
        if (is_null($tax)) {
            throw new InvalidArgumentException('non-nullable tax cannot be null');
        }
        $this->container['tax'] = $tax;

        return $this;
    }

    /**
     * Gets cancellation_policy
     *
     * @return \Repull\Model\PublishListingExpediaRequestCancellationPolicy|null
     */
    public function getCancellationPolicy(): ?\Repull\Model\PublishListingExpediaRequestCancellationPolicy
    {
        return $this->container['cancellation_policy'];
    }

    /**
     * Sets cancellation_policy
     *
     * @param \Repull\Model\PublishListingExpediaRequestCancellationPolicy|null $cancellation_policy cancellation_policy
     *
     * @return $this
     */
    public function setCancellationPolicy(?\Repull\Model\PublishListingExpediaRequestCancellationPolicy $cancellation_policy): static
    {
        if (is_null($cancellation_policy)) {
            throw new InvalidArgumentException('non-nullable cancellation_policy cannot be null');
        }
        $this->container['cancellation_policy'] = $cancellation_policy;

        return $this;
    }

    /**
     * Gets payment_methods
     *
     * @return array<string,mixed>|null
     */
    public function getPaymentMethods(): ?array
    {
        return $this->container['payment_methods'];
    }

    /**
     * Sets payment_methods
     *
     * @param array<string,mixed>|null $payment_methods Cards the property accepts, e.g. `{ \"cards\": [\"Visa\"] }`.
     *
     * @return $this
     */
    public function setPaymentMethods(?array $payment_methods): static
    {
        if (is_null($payment_methods)) {
            throw new InvalidArgumentException('non-nullable payment_methods cannot be null');
        }
        $this->container['payment_methods'] = $payment_methods;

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
     * @param bool|null $publish Creating a property: submit it for Expedia's review when done.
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
     * Gets unit_number
     *
     * @return string|null
     */
    public function getUnitNumber(): ?string
    {
        return $this->container['unit_number'];
    }

    /**
     * Sets unit_number
     *
     * @param string|null $unit_number Registration form's apartment or unit number (default: the listing's).
     *
     * @return $this
     */
    public function setUnitNumber(?string $unit_number): static
    {
        if (is_null($unit_number)) {
            throw new InvalidArgumentException('non-nullable unit_number cannot be null');
        }
        $this->container['unit_number'] = $unit_number;

        return $this;
    }

    /**
     * Gets host_type
     *
     * @return string|null
     */
    public function getHostType(): ?string
    {
        return $this->container['host_type'];
    }

    /**
     * Sets host_type
     *
     * @param string|null $host_type Registration form's host type (also acknowledges the registration statement).
     *
     * @return $this
     */
    public function setHostType(?string $host_type): static
    {
        if (is_null($host_type)) {
            throw new InvalidArgumentException('non-nullable host_type cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['host_type'] = $host_type;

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


