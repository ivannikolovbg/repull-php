<?php
/**
 * ReservationCapabilities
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
 * ReservationCapabilities Class Doc Comment
 *
 * @description Which reservation writes the API performs for this listing (or, on &#x60;GET /v1/connect/{provider}&#x60;, for any listing of that connection). Derived from the PMS connector, the connection, and its write policy — a flag is true only when all three allow it.
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class ReservationCapabilities implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'ReservationCapabilities';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'managed_by' => 'string',
        'provider' => 'string',
        'create' => 'bool',
        'modify' => 'bool',
        'cancel' => 'bool',
        'quote' => 'bool',
        'custom_price' => 'bool',
        'multi_unit' => 'bool',
        'group_hold_booking' => 'bool',
        'notes' => 'string',
        'verified_against' => 'string'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'managed_by' => null,
        'provider' => null,
        'create' => null,
        'modify' => null,
        'cancel' => null,
        'quote' => null,
        'custom_price' => null,
        'multi_unit' => null,
        'group_hold_booking' => null,
        'notes' => null,
        'verified_against' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'managed_by' => false,
        'provider' => true,
        'create' => false,
        'modify' => false,
        'cancel' => false,
        'quote' => false,
        'custom_price' => false,
        'multi_unit' => false,
        'group_hold_booking' => false,
        'notes' => false,
        'verified_against' => true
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
        'managed_by' => 'managedBy',
        'provider' => 'provider',
        'create' => 'create',
        'modify' => 'modify',
        'cancel' => 'cancel',
        'quote' => 'quote',
        'custom_price' => 'customPrice',
        'multi_unit' => 'multiUnit',
        'group_hold_booking' => 'groupHoldBooking',
        'notes' => 'notes',
        'verified_against' => 'verifiedAgainst'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'managed_by' => 'setManagedBy',
        'provider' => 'setProvider',
        'create' => 'setCreate',
        'modify' => 'setModify',
        'cancel' => 'setCancel',
        'quote' => 'setQuote',
        'custom_price' => 'setCustomPrice',
        'multi_unit' => 'setMultiUnit',
        'group_hold_booking' => 'setGroupHoldBooking',
        'notes' => 'setNotes',
        'verified_against' => 'setVerifiedAgainst'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'managed_by' => 'getManagedBy',
        'provider' => 'getProvider',
        'create' => 'getCreate',
        'modify' => 'getModify',
        'cancel' => 'getCancel',
        'quote' => 'getQuote',
        'custom_price' => 'getCustomPrice',
        'multi_unit' => 'getMultiUnit',
        'group_hold_booking' => 'getGroupHoldBooking',
        'notes' => 'getNotes',
        'verified_against' => 'getVerifiedAgainst'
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

    public const MANAGED_BY_PMS = 'pms';
    public const MANAGED_BY_REPULL = 'repull';
    public const VERIFIED_AGAINST_SANDBOX = 'sandbox';
    public const VERIFIED_AGAINST_VENDOR_DOCS = 'vendor_docs';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getManagedByAllowableValues()
    {
        return [
            self::MANAGED_BY_PMS,
            self::MANAGED_BY_REPULL,
        ];
    }

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getVerifiedAgainstAllowableValues()
    {
        return [
            self::VERIFIED_AGAINST_SANDBOX,
            self::VERIFIED_AGAINST_VENDOR_DOCS,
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
        $this->setIfExists('managed_by', $data ?? [], null);
        $this->setIfExists('provider', $data ?? [], null);
        $this->setIfExists('create', $data ?? [], null);
        $this->setIfExists('modify', $data ?? [], null);
        $this->setIfExists('cancel', $data ?? [], null);
        $this->setIfExists('quote', $data ?? [], null);
        $this->setIfExists('custom_price', $data ?? [], null);
        $this->setIfExists('multi_unit', $data ?? [], null);
        $this->setIfExists('group_hold_booking', $data ?? [], null);
        $this->setIfExists('notes', $data ?? [], null);
        $this->setIfExists('verified_against', $data ?? [], null);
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

        $allowedValues = self::getManagedByAllowableValues();
        if (!is_null($this->container['managed_by']) && !in_array($this->container['managed_by'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'managed_by', must be one of '%s'",
                $this->container['managed_by'],
                implode("', '", $allowedValues)
            );
        }

        $allowedValues = self::getVerifiedAgainstAllowableValues();
        if (!is_null($this->container['verified_against']) && !in_array($this->container['verified_against'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'verified_against', must be one of '%s'",
                $this->container['verified_against'],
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
     * Gets managed_by
     *
     * @return string|null
     */
    public function getManagedBy(): ?string
    {
        return $this->container['managed_by'];
    }

    /**
     * Sets managed_by
     *
     * @param string|null $managed_by `pms` — booked in the connected PMS; `repull` — a direct booking made in Repull.
     *
     * @return $this
     */
    public function setManagedBy(?string $managed_by): static
    {
        if (is_null($managed_by)) {
            throw new InvalidArgumentException('non-nullable managed_by cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['managed_by'] = $managed_by;

        return $this;
    }

    /**
     * Gets provider
     *
     * @return string|null
     */
    public function getProvider(): ?string
    {
        return $this->container['provider'];
    }

    /**
     * Sets provider
     *
     * @param string|null $provider provider
     *
     * @return $this
     */
    public function setProvider(?string $provider): static
    {
        if (is_null($provider)) {
            array_push($this->openAPINullablesSetToNull, 'provider');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('provider', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['provider'] = $provider;

        return $this;
    }

    /**
     * Gets create
     *
     * @return bool|null
     */
    public function getCreate(): ?bool
    {
        return $this->container['create'];
    }

    /**
     * Sets create
     *
     * @param bool|null $create `POST /v1/reservations`.
     *
     * @return $this
     */
    public function setCreate(?bool $create): static
    {
        if (is_null($create)) {
            throw new InvalidArgumentException('non-nullable create cannot be null');
        }
        $this->container['create'] = $create;

        return $this;
    }

    /**
     * Gets modify
     *
     * @return bool|null
     */
    public function getModify(): ?bool
    {
        return $this->container['modify'];
    }

    /**
     * Sets modify
     *
     * @param bool|null $modify `PATCH /v1/reservations/{id}`.
     *
     * @return $this
     */
    public function setModify(?bool $modify): static
    {
        if (is_null($modify)) {
            throw new InvalidArgumentException('non-nullable modify cannot be null');
        }
        $this->container['modify'] = $modify;

        return $this;
    }

    /**
     * Gets cancel
     *
     * @return bool|null
     */
    public function getCancel(): ?bool
    {
        return $this->container['cancel'];
    }

    /**
     * Sets cancel
     *
     * @param bool|null $cancel `POST /v1/reservations/{id}/cancel`.
     *
     * @return $this
     */
    public function setCancel(?bool $cancel): static
    {
        if (is_null($cancel)) {
            throw new InvalidArgumentException('non-nullable cancel cannot be null');
        }
        $this->container['cancel'] = $cancel;

        return $this;
    }

    /**
     * Gets quote
     *
     * @return bool|null
     */
    public function getQuote(): ?bool
    {
        return $this->container['quote'];
    }

    /**
     * Sets quote
     *
     * @param bool|null $quote `POST /v1/reservations/quote`.
     *
     * @return $this
     */
    public function setQuote(?bool $quote): static
    {
        if (is_null($quote)) {
            throw new InvalidArgumentException('non-nullable quote cannot be null');
        }
        $this->container['quote'] = $quote;

        return $this;
    }

    /**
     * Gets custom_price
     *
     * @return bool|null
     */
    public function getCustomPrice(): ?bool
    {
        return $this->container['custom_price'];
    }

    /**
     * Sets custom_price
     *
     * @param bool|null $custom_price `totalPrice` on create is honoured; otherwise the PMS (or the rate engine) prices the stay.
     *
     * @return $this
     */
    public function setCustomPrice(?bool $custom_price): static
    {
        if (is_null($custom_price)) {
            throw new InvalidArgumentException('non-nullable custom_price cannot be null');
        }
        $this->container['custom_price'] = $custom_price;

        return $this;
    }

    /**
     * Gets multi_unit
     *
     * @return bool|null
     */
    public function getMultiUnit(): ?bool
    {
        return $this->container['multi_unit'];
    }

    /**
     * Sets multi_unit
     *
     * @param bool|null $multi_unit `units` on `POST /v1/reservations`: several units (rooms) in one booking. Otherwise `422 pms_write_unsupported`.
     *
     * @return $this
     */
    public function setMultiUnit(?bool $multi_unit): static
    {
        if (is_null($multi_unit)) {
            throw new InvalidArgumentException('non-nullable multi_unit cannot be null');
        }
        $this->container['multi_unit'] = $multi_unit;

        return $this;
    }

    /**
     * Gets group_hold_booking
     *
     * @return bool|null
     */
    public function getGroupHoldBooking(): ?bool
    {
        return $this->container['group_hold_booking'];
    }

    /**
     * Sets group_hold_booking
     *
     * @param bool|null $group_hold_booking `groupHoldId` on `POST /v1/reservations`: book against a group hold (`/v1/group-holds`).
     *
     * @return $this
     */
    public function setGroupHoldBooking(?bool $group_hold_booking): static
    {
        if (is_null($group_hold_booking)) {
            throw new InvalidArgumentException('non-nullable group_hold_booking cannot be null');
        }
        $this->container['group_hold_booking'] = $group_hold_booking;

        return $this;
    }

    /**
     * Gets notes
     *
     * @return string|null
     */
    public function getNotes(): ?string
    {
        return $this->container['notes'];
    }

    /**
     * Sets notes
     *
     * @param string|null $notes What the flags do not say: limits, required access, and why something is off.
     *
     * @return $this
     */
    public function setNotes(?string $notes): static
    {
        if (is_null($notes)) {
            throw new InvalidArgumentException('non-nullable notes cannot be null');
        }
        $this->container['notes'] = $notes;

        return $this;
    }

    /**
     * Gets verified_against
     *
     * @return string|null
     */
    public function getVerifiedAgainst(): ?string
    {
        return $this->container['verified_against'];
    }

    /**
     * Sets verified_against
     *
     * @param string|null $verified_against `sandbox` — run end to end on the vendor sandbox (Mews, Cloudbeds); `vendor_docs` — verified against the vendor's API documentation only. Null for direct bookings.
     *
     * @return $this
     */
    public function setVerifiedAgainst(?string $verified_against): static
    {
        if (is_null($verified_against)) {
            array_push($this->openAPINullablesSetToNull, 'verified_against');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('verified_against', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['verified_against'] = $verified_against;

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


