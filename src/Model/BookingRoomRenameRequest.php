<?php
/**
 * BookingRoomRenameRequest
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
 * BookingRoomRenameRequest Class Doc Comment
 *
 * @description Body of &#x60;PATCH /v1/channels/booking/properties/{id}/rooms/{roomId}&#x60;. Send any of: a new name (&#x60;unitNameId&#x60; or &#x60;name&#x60;, optionally with &#x60;unitTypeId&#x60;); the room&#39;s occupancy (&#x60;maxGuests&#x60;, &#x60;maxAdults&#x60;, &#x60;maxChildren&#x60;); its bathrooms (&#x60;bathrooms&#x60; as a count, or &#x60;bathroomDetails&#x60; as the layout). Any other field is refused: prices, availability and restrictions are never sent from here.
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class BookingRoomRenameRequest implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'BookingRoomRenameRequest';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'max_guests' => 'int',
        'max_adults' => 'int',
        'max_children' => 'int',
        'bathrooms' => 'int',
        'bathroom_details' => '\Repull\Model\BookingRoomRenameRequestBathroomDetailsInner[]',
        'unit_name_id' => 'int',
        'name' => 'string',
        'unit_type_id' => 'int'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'max_guests' => null,
        'max_adults' => null,
        'max_children' => null,
        'bathrooms' => null,
        'bathroom_details' => null,
        'unit_name_id' => null,
        'name' => null,
        'unit_type_id' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'max_guests' => false,
        'max_adults' => false,
        'max_children' => false,
        'bathrooms' => false,
        'bathroom_details' => false,
        'unit_name_id' => false,
        'name' => false,
        'unit_type_id' => false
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
        'max_guests' => 'maxGuests',
        'max_adults' => 'maxAdults',
        'max_children' => 'maxChildren',
        'bathrooms' => 'bathrooms',
        'bathroom_details' => 'bathroomDetails',
        'unit_name_id' => 'unitNameId',
        'name' => 'name',
        'unit_type_id' => 'unitTypeId'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'max_guests' => 'setMaxGuests',
        'max_adults' => 'setMaxAdults',
        'max_children' => 'setMaxChildren',
        'bathrooms' => 'setBathrooms',
        'bathroom_details' => 'setBathroomDetails',
        'unit_name_id' => 'setUnitNameId',
        'name' => 'setName',
        'unit_type_id' => 'setUnitTypeId'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'max_guests' => 'getMaxGuests',
        'max_adults' => 'getMaxAdults',
        'max_children' => 'getMaxChildren',
        'bathrooms' => 'getBathrooms',
        'bathroom_details' => 'getBathroomDetails',
        'unit_name_id' => 'getUnitNameId',
        'name' => 'getName',
        'unit_type_id' => 'getUnitTypeId'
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
        $this->setIfExists('max_guests', $data ?? [], null);
        $this->setIfExists('max_adults', $data ?? [], null);
        $this->setIfExists('max_children', $data ?? [], null);
        $this->setIfExists('bathrooms', $data ?? [], null);
        $this->setIfExists('bathroom_details', $data ?? [], null);
        $this->setIfExists('unit_name_id', $data ?? [], null);
        $this->setIfExists('name', $data ?? [], null);
        $this->setIfExists('unit_type_id', $data ?? [], null);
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

        if (!is_null($this->container['max_guests']) && ($this->container['max_guests'] > 100)) {
            $invalidProperties[] = "invalid value for 'max_guests', must be smaller than or equal to 100.";
        }

        if (!is_null($this->container['max_guests']) && ($this->container['max_guests'] < 1)) {
            $invalidProperties[] = "invalid value for 'max_guests', must be bigger than or equal to 1.";
        }

        if (!is_null($this->container['max_adults']) && ($this->container['max_adults'] > 100)) {
            $invalidProperties[] = "invalid value for 'max_adults', must be smaller than or equal to 100.";
        }

        if (!is_null($this->container['max_adults']) && ($this->container['max_adults'] < 1)) {
            $invalidProperties[] = "invalid value for 'max_adults', must be bigger than or equal to 1.";
        }

        if (!is_null($this->container['max_children']) && ($this->container['max_children'] > 100)) {
            $invalidProperties[] = "invalid value for 'max_children', must be smaller than or equal to 100.";
        }

        if (!is_null($this->container['max_children']) && ($this->container['max_children'] < 0)) {
            $invalidProperties[] = "invalid value for 'max_children', must be bigger than or equal to 0.";
        }

        if (!is_null($this->container['bathrooms']) && ($this->container['bathrooms'] > 20)) {
            $invalidProperties[] = "invalid value for 'bathrooms', must be smaller than or equal to 20.";
        }

        if (!is_null($this->container['bathrooms']) && ($this->container['bathrooms'] < 0)) {
            $invalidProperties[] = "invalid value for 'bathrooms', must be bigger than or equal to 0.";
        }

        if (!is_null($this->container['bathroom_details']) && (count($this->container['bathroom_details']) > 20)) {
            $invalidProperties[] = "invalid value for 'bathroom_details', number of items must be less than or equal to 20.";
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
     * Gets max_guests
     *
     * @return int|null
     */
    public function getMaxGuests(): ?int
    {
        return $this->container['max_guests'];
    }

    /**
     * Sets max_guests
     *
     * @param int|null $max_guests Max guests in the room.
     *
     * @return $this
     */
    public function setMaxGuests(?int $max_guests): static
    {
        if (is_null($max_guests)) {
            throw new InvalidArgumentException('non-nullable max_guests cannot be null');
        }

        if (($max_guests > 100)) {
            throw new InvalidArgumentException('invalid value for $max_guests when calling BookingRoomRenameRequest., must be smaller than or equal to 100.');
        }
        if (($max_guests < 1)) {
            throw new InvalidArgumentException('invalid value for $max_guests when calling BookingRoomRenameRequest., must be bigger than or equal to 1.');
        }

        $this->container['max_guests'] = $max_guests;

        return $this;
    }

    /**
     * Gets max_adults
     *
     * @return int|null
     */
    public function getMaxAdults(): ?int
    {
        return $this->container['max_adults'];
    }

    /**
     * Sets max_adults
     *
     * @param int|null $max_adults Max adults, at most max guests. Booking.com prices an RLO rate for up to this many adults.
     *
     * @return $this
     */
    public function setMaxAdults(?int $max_adults): static
    {
        if (is_null($max_adults)) {
            throw new InvalidArgumentException('non-nullable max_adults cannot be null');
        }

        if (($max_adults > 100)) {
            throw new InvalidArgumentException('invalid value for $max_adults when calling BookingRoomRenameRequest., must be smaller than or equal to 100.');
        }
        if (($max_adults < 1)) {
            throw new InvalidArgumentException('invalid value for $max_adults when calling BookingRoomRenameRequest., must be bigger than or equal to 1.');
        }

        $this->container['max_adults'] = $max_adults;

        return $this;
    }

    /**
     * Gets max_children
     *
     * @return int|null
     */
    public function getMaxChildren(): ?int
    {
        return $this->container['max_children'];
    }

    /**
     * Sets max_children
     *
     * @param int|null $max_children Max children (ages 3-17), at most max guests. Infants are left as they are.
     *
     * @return $this
     */
    public function setMaxChildren(?int $max_children): static
    {
        if (is_null($max_children)) {
            throw new InvalidArgumentException('non-nullable max_children cannot be null');
        }

        if (($max_children > 100)) {
            throw new InvalidArgumentException('invalid value for $max_children when calling BookingRoomRenameRequest., must be smaller than or equal to 100.');
        }
        if (($max_children < 0)) {
            throw new InvalidArgumentException('invalid value for $max_children when calling BookingRoomRenameRequest., must be bigger than or equal to 0.');
        }

        $this->container['max_children'] = $max_children;

        return $this;
    }

    /**
     * Gets bathrooms
     *
     * @return int|null
     */
    public function getBathrooms(): ?int
    {
        return $this->container['bathrooms'];
    }

    /**
     * Sets bathrooms
     *
     * @param int|null $bathrooms How many bathrooms the room has. Booking.com's existing bathrooms (and where they are) are kept; private ones are added or the last ones removed to reach the count. Send this or `bathroomDetails`.
     *
     * @return $this
     */
    public function setBathrooms(?int $bathrooms): static
    {
        if (is_null($bathrooms)) {
            throw new InvalidArgumentException('non-nullable bathrooms cannot be null');
        }

        if (($bathrooms > 20)) {
            throw new InvalidArgumentException('invalid value for $bathrooms when calling BookingRoomRenameRequest., must be smaller than or equal to 20.');
        }
        if (($bathrooms < 0)) {
            throw new InvalidArgumentException('invalid value for $bathrooms when calling BookingRoomRenameRequest., must be bigger than or equal to 0.');
        }

        $this->container['bathrooms'] = $bathrooms;

        return $this;
    }

    /**
     * Gets bathroom_details
     *
     * @return \Repull\Model\BookingRoomRenameRequestBathroomDetailsInner[]|null
     */
    public function getBathroomDetails(): ?array
    {
        return $this->container['bathroom_details'];
    }

    /**
     * Sets bathroom_details
     *
     * @param \Repull\Model\BookingRoomRenameRequestBathroomDetailsInner[]|null $bathroom_details The room's bathrooms, exactly: replaces what Booking.com has. `[]` removes them all. Send this or `bathrooms`.
     *
     * @return $this
     */
    public function setBathroomDetails(?array $bathroom_details): static
    {
        if (is_null($bathroom_details)) {
            throw new InvalidArgumentException('non-nullable bathroom_details cannot be null');
        }

        if ((count($bathroom_details) > 20)) {
            throw new InvalidArgumentException('invalid value for $bathroom_details when calling BookingRoomRenameRequest., number of items must be less than or equal to 20.');
        }
        $this->container['bathroom_details'] = $bathroom_details;

        return $this;
    }

    /**
     * Gets unit_name_id
     *
     * @return int|null
     */
    public function getUnitNameId(): ?int
    {
        return $this->container['unit_name_id'];
    }

    /**
     * Sets unit_name_id
     *
     * @param int|null $unit_name_id Booking.com unit name id, from `GET …/rooms/{roomId}/names`.
     *
     * @return $this
     */
    public function setUnitNameId(?int $unit_name_id): static
    {
        if (is_null($unit_name_id)) {
            throw new InvalidArgumentException('non-nullable unit_name_id cannot be null');
        }
        $this->container['unit_name_id'] = $unit_name_id;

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
     * @param string|null $name The exact text of a Booking.com unit name (case-insensitive), resolved to its id.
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
     * Gets unit_type_id
     *
     * @return int|null
     */
    public function getUnitTypeId(): ?int
    {
        return $this->container['unit_type_id'];
    }

    /**
     * Sets unit_type_id
     *
     * @param int|null $unit_type_id Change the room's unit type too (one of `unitTypes[].unitTypeId` from `GET …/rooms/{roomId}/names`). Needs a name of that type. The room's beds and sub-rooms stay as they are.
     *
     * @return $this
     */
    public function setUnitTypeId(?int $unit_type_id): static
    {
        if (is_null($unit_type_id)) {
            throw new InvalidArgumentException('non-nullable unit_type_id cannot be null');
        }
        $this->container['unit_type_id'] = $unit_type_id;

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


