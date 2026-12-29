<?php
/**
 * AirbnbConnection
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
 * AirbnbConnection Class Doc Comment
 *
 * @description An Airbnb-side connection record for a listing. The same property may appear under multiple connections if it has been linked from multiple Airbnb host accounts.
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class AirbnbConnection implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'AirbnbConnection';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'id' => 'string',
        'airbnb_id' => 'string',
        'account_id' => 'string',
        'account_name' => 'string',
        'host_id' => 'string',
        'host_name' => 'string',
        'active' => 'bool',
        'sync_enabled' => 'bool',
        'primary' => 'bool',
        'markup' => 'string',
        'sync_category' => 'string',
        'writable' => 'bool',
        'airbnb_property_id' => 'string',
        'airbnb_standing' => '\Repull\Model\AirbnbListingStanding',
        'created_at' => '\DateTime',
        'locked_fields' => 'string[]',
        'amenities' => '\Repull\Model\AirbnbConnectionAmenitiesInner[]',
        'accessibility_amenities' => '\Repull\Model\AirbnbConnectionAccessibilityAmenitiesInner[]'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'id' => null,
        'airbnb_id' => null,
        'account_id' => null,
        'account_name' => null,
        'host_id' => null,
        'host_name' => null,
        'active' => null,
        'sync_enabled' => null,
        'primary' => null,
        'markup' => null,
        'sync_category' => null,
        'writable' => null,
        'airbnb_property_id' => null,
        'airbnb_standing' => null,
        'created_at' => 'date-time',
        'locked_fields' => null,
        'amenities' => null,
        'accessibility_amenities' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'id' => false,
        'airbnb_id' => false,
        'account_id' => true,
        'account_name' => true,
        'host_id' => true,
        'host_name' => true,
        'active' => false,
        'sync_enabled' => false,
        'primary' => false,
        'markup' => true,
        'sync_category' => true,
        'writable' => false,
        'airbnb_property_id' => true,
        'airbnb_standing' => true,
        'created_at' => false,
        'locked_fields' => false,
        'amenities' => true,
        'accessibility_amenities' => true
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
        'id' => 'id',
        'airbnb_id' => 'airbnbId',
        'account_id' => 'accountId',
        'account_name' => 'accountName',
        'host_id' => 'hostId',
        'host_name' => 'hostName',
        'active' => 'active',
        'sync_enabled' => 'syncEnabled',
        'primary' => 'primary',
        'markup' => 'markup',
        'sync_category' => 'syncCategory',
        'writable' => 'writable',
        'airbnb_property_id' => 'airbnbPropertyId',
        'airbnb_standing' => 'airbnbStanding',
        'created_at' => 'createdAt',
        'locked_fields' => 'lockedFields',
        'amenities' => 'amenities',
        'accessibility_amenities' => 'accessibility_amenities'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'id' => 'setId',
        'airbnb_id' => 'setAirbnbId',
        'account_id' => 'setAccountId',
        'account_name' => 'setAccountName',
        'host_id' => 'setHostId',
        'host_name' => 'setHostName',
        'active' => 'setActive',
        'sync_enabled' => 'setSyncEnabled',
        'primary' => 'setPrimary',
        'markup' => 'setMarkup',
        'sync_category' => 'setSyncCategory',
        'writable' => 'setWritable',
        'airbnb_property_id' => 'setAirbnbPropertyId',
        'airbnb_standing' => 'setAirbnbStanding',
        'created_at' => 'setCreatedAt',
        'locked_fields' => 'setLockedFields',
        'amenities' => 'setAmenities',
        'accessibility_amenities' => 'setAccessibilityAmenities'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'id' => 'getId',
        'airbnb_id' => 'getAirbnbId',
        'account_id' => 'getAccountId',
        'account_name' => 'getAccountName',
        'host_id' => 'getHostId',
        'host_name' => 'getHostName',
        'active' => 'getActive',
        'sync_enabled' => 'getSyncEnabled',
        'primary' => 'getPrimary',
        'markup' => 'getMarkup',
        'sync_category' => 'getSyncCategory',
        'writable' => 'getWritable',
        'airbnb_property_id' => 'getAirbnbPropertyId',
        'airbnb_standing' => 'getAirbnbStanding',
        'created_at' => 'getCreatedAt',
        'locked_fields' => 'getLockedFields',
        'amenities' => 'getAmenities',
        'accessibility_amenities' => 'getAccessibilityAmenities'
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

    public const SYNC_CATEGORY_SYNC_ALL = 'sync_all';
    public const SYNC_CATEGORY_SYNC_RATES_AND_AVAILABILITY = 'sync_rates_and_availability';
    public const SYNC_CATEGORY_NONE = 'none';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getSyncCategoryAllowableValues()
    {
        return [
            self::SYNC_CATEGORY_SYNC_ALL,
            self::SYNC_CATEGORY_SYNC_RATES_AND_AVAILABILITY,
            self::SYNC_CATEGORY_NONE,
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
        $this->setIfExists('id', $data ?? [], null);
        $this->setIfExists('airbnb_id', $data ?? [], null);
        $this->setIfExists('account_id', $data ?? [], null);
        $this->setIfExists('account_name', $data ?? [], null);
        $this->setIfExists('host_id', $data ?? [], null);
        $this->setIfExists('host_name', $data ?? [], null);
        $this->setIfExists('active', $data ?? [], null);
        $this->setIfExists('sync_enabled', $data ?? [], null);
        $this->setIfExists('primary', $data ?? [], null);
        $this->setIfExists('markup', $data ?? [], null);
        $this->setIfExists('sync_category', $data ?? [], null);
        $this->setIfExists('writable', $data ?? [], null);
        $this->setIfExists('airbnb_property_id', $data ?? [], null);
        $this->setIfExists('airbnb_standing', $data ?? [], null);
        $this->setIfExists('created_at', $data ?? [], null);
        $this->setIfExists('locked_fields', $data ?? [], null);
        $this->setIfExists('amenities', $data ?? [], null);
        $this->setIfExists('accessibility_amenities', $data ?? [], null);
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

        $allowedValues = self::getSyncCategoryAllowableValues();
        if (!is_null($this->container['sync_category']) && !in_array($this->container['sync_category'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'sync_category', must be one of '%s'",
                $this->container['sync_category'],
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
     * @param string|null $id Connection row id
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
     * Gets airbnb_id
     *
     * @return string|null
     */
    public function getAirbnbId(): ?string
    {
        return $this->container['airbnb_id'];
    }

    /**
     * Sets airbnb_id
     *
     * @param string|null $airbnb_id Airbnb-side listing id
     *
     * @return $this
     */
    public function setAirbnbId(?string $airbnb_id): static
    {
        if (is_null($airbnb_id)) {
            throw new InvalidArgumentException('non-nullable airbnb_id cannot be null');
        }
        $this->container['airbnb_id'] = $airbnb_id;

        return $this;
    }

    /**
     * Gets account_id
     *
     * @return string|null
     */
    public function getAccountId(): ?string
    {
        return $this->container['account_id'];
    }

    /**
     * Sets account_id
     *
     * @param string|null $account_id Which connected Airbnb account this row belongs to — the Airbnb host id, as a string (they exceed 2^53). The same value `?account_id=` accepts and `GET /v1/connect/airbnb` returns as `accounts[].externalAccountId`.
     *
     * @return $this
     */
    public function setAccountId(?string $account_id): static
    {
        if (is_null($account_id)) {
            array_push($this->openAPINullablesSetToNull, 'account_id');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('account_id', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['account_id'] = $account_id;

        return $this;
    }

    /**
     * Gets account_name
     *
     * @return string|null
     */
    public function getAccountName(): ?string
    {
        return $this->container['account_name'];
    }

    /**
     * Sets account_name
     *
     * @param string|null $account_name Display name of that connected Airbnb account.
     *
     * @return $this
     */
    public function setAccountName(?string $account_name): static
    {
        if (is_null($account_name)) {
            array_push($this->openAPINullablesSetToNull, 'account_name');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('account_name', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['account_name'] = $account_name;

        return $this;
    }

    /**
     * Gets host_id
     *
     * @return string|null
     */
    public function getHostId(): ?string
    {
        return $this->container['host_id'];
    }

    /**
     * Sets host_id
     *
     * @param string|null $host_id Alias of `accountId`, kept for compatibility — same Airbnb host id, same string.
     *
     * @return $this
     */
    public function setHostId(?string $host_id): static
    {
        if (is_null($host_id)) {
            array_push($this->openAPINullablesSetToNull, 'host_id');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('host_id', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['host_id'] = $host_id;

        return $this;
    }

    /**
     * Gets host_name
     *
     * @return string|null
     */
    public function getHostName(): ?string
    {
        return $this->container['host_name'];
    }

    /**
     * Sets host_name
     *
     * @param string|null $host_name Alias of `accountName`, kept for compatibility.
     *
     * @return $this
     */
    public function setHostName(?string $host_name): static
    {
        if (is_null($host_name)) {
            array_push($this->openAPINullablesSetToNull, 'host_name');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('host_name', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['host_name'] = $host_name;

        return $this;
    }

    /**
     * Gets active
     *
     * @return bool|null
     */
    public function getActive(): ?bool
    {
        return $this->container['active'];
    }

    /**
     * Sets active
     *
     * @param bool|null $active active
     *
     * @return $this
     */
    public function setActive(?bool $active): static
    {
        if (is_null($active)) {
            throw new InvalidArgumentException('non-nullable active cannot be null');
        }
        $this->container['active'] = $active;

        return $this;
    }

    /**
     * Gets sync_enabled
     *
     * @return bool|null
     */
    public function getSyncEnabled(): ?bool
    {
        return $this->container['sync_enabled'];
    }

    /**
     * Sets sync_enabled
     *
     * @param bool|null $sync_enabled sync_enabled
     *
     * @return $this
     */
    public function setSyncEnabled(?bool $sync_enabled): static
    {
        if (is_null($sync_enabled)) {
            throw new InvalidArgumentException('non-nullable sync_enabled cannot be null');
        }
        $this->container['sync_enabled'] = $sync_enabled;

        return $this;
    }

    /**
     * Gets primary
     *
     * @return bool|null
     */
    public function getPrimary(): ?bool
    {
        return $this->container['primary'];
    }

    /**
     * Sets primary
     *
     * @param bool|null $primary primary
     *
     * @return $this
     */
    public function setPrimary(?bool $primary): static
    {
        if (is_null($primary)) {
            throw new InvalidArgumentException('non-nullable primary cannot be null');
        }
        $this->container['primary'] = $primary;

        return $this;
    }

    /**
     * Gets markup
     *
     * @return string|null
     */
    public function getMarkup(): ?string
    {
        return $this->container['markup'];
    }

    /**
     * Sets markup
     *
     * @param string|null $markup The Airbnb markup as a fraction: \"0.35\" = +35% on the listing's own price. Read or set it as a percentage with `/v1/listings/{id}/markups`.
     *
     * @return $this
     */
    public function setMarkup(?string $markup): static
    {
        if (is_null($markup)) {
            array_push($this->openAPINullablesSetToNull, 'markup');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('markup', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['markup'] = $markup;

        return $this;
    }

    /**
     * Gets sync_category
     *
     * @return string|null
     */
    public function getSyncCategory(): ?string
    {
        return $this->container['sync_category'];
    }

    /**
     * Sets sync_category
     *
     * @param string|null $sync_category Airbnb's own API sync decision for THIS listing, as Airbnb reports it. Airbnb authorises sync one listing at a time, so a connected account can still contain listings it will not accept writes for.  - `sync_all` — Repull manages content, rates and availability. - `sync_rates_and_availability` — Repull manages rates and availability; listing content is managed by the host on Airbnb. - `none` — the listing is **not** connected to Repull on Airbnb's side. Every write to it is refused with `403 listing_not_api_connected`; Repull switches it on through Airbnb's API (there is no setting for it in Airbnb): reconnect the account with Full access, or use the `relist` action on `POST /v1/channels/airbnb/listings/{id}` for one listing.  `null` when the listing has not synced yet. Not to be confused with `syncEnabled`, which is a Repull-side flag and says nothing about what Airbnb accepts.
     *
     * @return $this
     */
    public function setSyncCategory(?string $sync_category): static
    {
        if (is_null($sync_category)) {
            array_push($this->openAPINullablesSetToNull, 'sync_category');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('sync_category', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['sync_category'] = $sync_category;

        return $this;
    }

    /**
     * Gets writable
     *
     * @return bool|null
     */
    public function getWritable(): ?bool
    {
        return $this->container['writable'];
    }

    /**
     * Sets writable
     *
     * @param bool|null $writable Whether Repull will send a write for this listing to Airbnb. `false` exactly when `syncCategory` is `none` — such a write is refused with `403 listing_not_api_connected` before anything reaches Airbnb. Check this before a portfolio-wide push instead of discovering it one 403 at a time.
     *
     * @return $this
     */
    public function setWritable(?bool $writable): static
    {
        if (is_null($writable)) {
            throw new InvalidArgumentException('non-nullable writable cannot be null');
        }
        $this->container['writable'] = $writable;

        return $this;
    }

    /**
     * Gets airbnb_property_id
     *
     * @return string|null
     */
    public function getAirbnbPropertyId(): ?string
    {
        return $this->container['airbnb_property_id'];
    }

    /**
     * Sets airbnb_property_id
     *
     * @param string|null $airbnb_property_id `GET /v1/channels/airbnb/listings/{id}`. The Airbnb property this listing is grouped into, else `null`. Airbnb groups B&B and serviced-apartment listings that share a host and an address into a property; the property then owns check-in/out, pets and events, Instant Book, the cancellation policy (non-refundable option included), the location, directions and the house manual, and a change to those reaches every room. Repull routes such writes to the property and reports it in `appliedTo`. Also the hotel id `airbnb:<propertyId>` in `GET /v1/hotels`. Refreshed daily.
     *
     * @return $this
     */
    public function setAirbnbPropertyId(?string $airbnb_property_id): static
    {
        if (is_null($airbnb_property_id)) {
            array_push($this->openAPINullablesSetToNull, 'airbnb_property_id');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('airbnb_property_id', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['airbnb_property_id'] = $airbnb_property_id;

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
     * @param \Repull\Model\AirbnbListingStanding|null $airbnb_standing This Airbnb listing's Guest Favorite badge, quality score and Superhost flag. `null` when the listing has not synced yet.
     *
     * @return $this
     */
    public function setAirbnbStanding(?\Repull\Model\AirbnbListingStanding $airbnb_standing): static
    {
        if (is_null($airbnb_standing)) {
            array_push($this->openAPINullablesSetToNull, 'airbnb_standing');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('airbnb_standing', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['airbnb_standing'] = $airbnb_standing;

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
     * Gets locked_fields
     *
     * @return string[]|null
     */
    public function getLockedFields(): ?array
    {
        return $this->container['locked_fields'];
    }

    /**
     * Sets locked_fields
     *
     * @param string[]|null $locked_fields Fields Airbnb has locked from API updates on this listing — `property_type_category`, `name`, `check_in_option`, `summary`, `space`, individual amenities, … Airbnb locks a field when the host edits it on Airbnb (pricing and availability are never locked). It does not refuse a write to a locked field: it returns 200, reports the field as locked, and applies nothing. Check this before a content write; `[]` means nothing is known to be locked. The host can unlock a field on Airbnb (desktop): Listings → the listing → Listing editor → Settings → Edit preferences → Property management software → “Manage from … app instead”; after that, API writes to it apply again. Airbnb help article: https://www.airbnb.com/help/article/2973. Recorded at sync time, so a lock added or removed on Airbnb since the last sync shows up on the write instead (as `blockedFields` in the response).
     *
     * @return $this
     */
    public function setLockedFields(?array $locked_fields): static
    {
        if (is_null($locked_fields)) {
            throw new InvalidArgumentException('non-nullable locked_fields cannot be null');
        }
        $this->container['locked_fields'] = $locked_fields;

        return $this;
    }

    /**
     * Gets amenities
     *
     * @return \Repull\Model\AirbnbConnectionAmenitiesInner[]|null
     */
    public function getAmenities(): ?array
    {
        return $this->container['amenities'];
    }

    /**
     * Sets amenities
     *
     * @param \Repull\Model\AirbnbConnectionAmenitiesInner[]|null $amenities Present only when `?include=amenities` is passed. Sourced from the local `listings_airbnb_amenities` cache (populated by the Airbnb sync worker). Returns `null` when the cache is empty for this connection — see the top-level `dataFreshness` envelope to disambiguate \"never synced\" vs \"host disconnected\" vs \"fresh and genuinely empty\".
     *
     * @return $this
     */
    public function setAmenities(?array $amenities): static
    {
        if (is_null($amenities)) {
            array_push($this->openAPINullablesSetToNull, 'amenities');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('amenities', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['amenities'] = $amenities;

        return $this;
    }

    /**
     * Gets accessibility_amenities
     *
     * @return \Repull\Model\AirbnbConnectionAccessibilityAmenitiesInner[]|null
     */
    public function getAccessibilityAmenities(): ?array
    {
        return $this->container['accessibility_amenities'];
    }

    /**
     * Sets accessibility_amenities
     *
     * @param \Repull\Model\AirbnbConnectionAccessibilityAmenitiesInner[]|null $accessibility_amenities Present only when `?include=amenities` is passed. Accessibility-tagged subset of the local amenity cache (step-free access, wide doorways, grab rails, disabled parking, wheelchair, accessible-height fixtures, hoists, etc). Returns an empty array when amenities synced but none qualify as accessibility; returns `null` when the cache is empty for this connection (use `dataFreshness` to disambiguate \"never synced\" from \"fresh and genuinely empty\").
     *
     * @return $this
     */
    public function setAccessibilityAmenities(?array $accessibility_amenities): static
    {
        if (is_null($accessibility_amenities)) {
            array_push($this->openAPINullablesSetToNull, 'accessibility_amenities');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('accessibility_amenities', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['accessibility_amenities'] = $accessibility_amenities;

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


