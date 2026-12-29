<?php
/**
 * Promotion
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
 * Promotion Class Doc Comment
 *
 * @description One promotion on one listing. Airbnb sets the discount for its promotions (&#x60;discount.setBy: channel&#x60;); Booking.com promotions belong to the property and list the rooms they cover in &#x60;appliesTo&#x60;. Expedia promotions belong to the Expedia property the listing is a unit of and list the rate plans they cover in &#x60;appliesTo.ratePlans&#x60;; their &#x60;id&#x60; is Expedia’s promotion id (a UUID for a member-only deal with tiers).
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class Promotion implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'Promotion';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'id' => 'string',
        'listing_id' => 'string',
        'channel' => 'string',
        'type' => '\Repull\Model\PromotionType',
        'channel_type' => 'string',
        'external_id' => 'string',
        'channel_property_id' => 'string',
        'name' => 'string',
        'status' => 'string',
        'managed_by' => 'string',
        'managed_key' => 'string',
        'editable' => 'bool',
        'removable' => 'bool',
        'discount' => '\Repull\Model\PromotionDiscount',
        'rules' => '\Repull\Model\PromotionRules',
        'applies_to' => '\Repull\Model\PromotionAppliesTo',
        'usage' => '\Repull\Model\PromotionUsage',
        'expires_at' => '\DateTime',
        'synced_at' => '\DateTime',
        'blackout_dates' => '\DateTime[]',
        'blackout_quota' => '\Repull\Model\PromotionBlackoutQuotaInner[]'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'id' => null,
        'listing_id' => null,
        'channel' => null,
        'type' => null,
        'channel_type' => null,
        'external_id' => null,
        'channel_property_id' => null,
        'name' => null,
        'status' => null,
        'managed_by' => null,
        'managed_key' => null,
        'editable' => null,
        'removable' => null,
        'discount' => null,
        'rules' => null,
        'applies_to' => null,
        'usage' => null,
        'expires_at' => 'date-time',
        'synced_at' => 'date-time',
        'blackout_dates' => 'date',
        'blackout_quota' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'id' => false,
        'listing_id' => false,
        'channel' => false,
        'type' => false,
        'channel_type' => false,
        'external_id' => false,
        'channel_property_id' => false,
        'name' => true,
        'status' => false,
        'managed_by' => false,
        'managed_key' => true,
        'editable' => false,
        'removable' => false,
        'discount' => false,
        'rules' => false,
        'applies_to' => true,
        'usage' => true,
        'expires_at' => true,
        'synced_at' => false,
        'blackout_dates' => false,
        'blackout_quota' => false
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
        'listing_id' => 'listingId',
        'channel' => 'channel',
        'type' => 'type',
        'channel_type' => 'channelType',
        'external_id' => 'externalId',
        'channel_property_id' => 'channelPropertyId',
        'name' => 'name',
        'status' => 'status',
        'managed_by' => 'managedBy',
        'managed_key' => 'managedKey',
        'editable' => 'editable',
        'removable' => 'removable',
        'discount' => 'discount',
        'rules' => 'rules',
        'applies_to' => 'appliesTo',
        'usage' => 'usage',
        'expires_at' => 'expiresAt',
        'synced_at' => 'syncedAt',
        'blackout_dates' => 'blackoutDates',
        'blackout_quota' => 'blackoutQuota'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'id' => 'setId',
        'listing_id' => 'setListingId',
        'channel' => 'setChannel',
        'type' => 'setType',
        'channel_type' => 'setChannelType',
        'external_id' => 'setExternalId',
        'channel_property_id' => 'setChannelPropertyId',
        'name' => 'setName',
        'status' => 'setStatus',
        'managed_by' => 'setManagedBy',
        'managed_key' => 'setManagedKey',
        'editable' => 'setEditable',
        'removable' => 'setRemovable',
        'discount' => 'setDiscount',
        'rules' => 'setRules',
        'applies_to' => 'setAppliesTo',
        'usage' => 'setUsage',
        'expires_at' => 'setExpiresAt',
        'synced_at' => 'setSyncedAt',
        'blackout_dates' => 'setBlackoutDates',
        'blackout_quota' => 'setBlackoutQuota'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'id' => 'getId',
        'listing_id' => 'getListingId',
        'channel' => 'getChannel',
        'type' => 'getType',
        'channel_type' => 'getChannelType',
        'external_id' => 'getExternalId',
        'channel_property_id' => 'getChannelPropertyId',
        'name' => 'getName',
        'status' => 'getStatus',
        'managed_by' => 'getManagedBy',
        'managed_key' => 'getManagedKey',
        'editable' => 'getEditable',
        'removable' => 'getRemovable',
        'discount' => 'getDiscount',
        'rules' => 'getRules',
        'applies_to' => 'getAppliesTo',
        'usage' => 'getUsage',
        'expires_at' => 'getExpiresAt',
        'synced_at' => 'getSyncedAt',
        'blackout_dates' => 'getBlackoutDates',
        'blackout_quota' => 'getBlackoutQuota'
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

    public const CHANNEL_AIRBNB = 'airbnb';
    public const CHANNEL_BOOKING = 'booking';
    public const CHANNEL_EXPEDIA = 'expedia';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_SCHEDULED = 'scheduled';
    public const STATUS_ELIGIBLE = 'eligible';
    public const STATUS_INACTIVE = 'inactive';
    public const STATUS_EXPIRED = 'expired';
    public const MANAGED_BY_API = 'api';
    public const MANAGED_BY_CHANNEL = 'channel';
    public const MANAGED_KEY_WEEKLY_DISCOUNT = 'weekly_discount';
    public const MANAGED_KEY_MONTHLY_DISCOUNT = 'monthly_discount';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getChannelAllowableValues()
    {
        return [
            self::CHANNEL_AIRBNB,
            self::CHANNEL_BOOKING,
            self::CHANNEL_EXPEDIA,
        ];
    }

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getStatusAllowableValues()
    {
        return [
            self::STATUS_ACTIVE,
            self::STATUS_SCHEDULED,
            self::STATUS_ELIGIBLE,
            self::STATUS_INACTIVE,
            self::STATUS_EXPIRED,
        ];
    }

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getManagedByAllowableValues()
    {
        return [
            self::MANAGED_BY_API,
            self::MANAGED_BY_CHANNEL,
        ];
    }

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getManagedKeyAllowableValues()
    {
        return [
            self::MANAGED_KEY_WEEKLY_DISCOUNT,
            self::MANAGED_KEY_MONTHLY_DISCOUNT,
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
        $this->setIfExists('listing_id', $data ?? [], null);
        $this->setIfExists('channel', $data ?? [], null);
        $this->setIfExists('type', $data ?? [], null);
        $this->setIfExists('channel_type', $data ?? [], null);
        $this->setIfExists('external_id', $data ?? [], null);
        $this->setIfExists('channel_property_id', $data ?? [], null);
        $this->setIfExists('name', $data ?? [], null);
        $this->setIfExists('status', $data ?? [], null);
        $this->setIfExists('managed_by', $data ?? [], null);
        $this->setIfExists('managed_key', $data ?? [], null);
        $this->setIfExists('editable', $data ?? [], null);
        $this->setIfExists('removable', $data ?? [], null);
        $this->setIfExists('discount', $data ?? [], null);
        $this->setIfExists('rules', $data ?? [], null);
        $this->setIfExists('applies_to', $data ?? [], null);
        $this->setIfExists('usage', $data ?? [], null);
        $this->setIfExists('expires_at', $data ?? [], null);
        $this->setIfExists('synced_at', $data ?? [], null);
        $this->setIfExists('blackout_dates', $data ?? [], null);
        $this->setIfExists('blackout_quota', $data ?? [], null);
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

        $allowedValues = self::getChannelAllowableValues();
        if (!is_null($this->container['channel']) && !in_array($this->container['channel'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'channel', must be one of '%s'",
                $this->container['channel'],
                implode("', '", $allowedValues)
            );
        }

        $allowedValues = self::getStatusAllowableValues();
        if (!is_null($this->container['status']) && !in_array($this->container['status'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'status', must be one of '%s'",
                $this->container['status'],
                implode("', '", $allowedValues)
            );
        }

        $allowedValues = self::getManagedByAllowableValues();
        if (!is_null($this->container['managed_by']) && !in_array($this->container['managed_by'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'managed_by', must be one of '%s'",
                $this->container['managed_by'],
                implode("', '", $allowedValues)
            );
        }

        $allowedValues = self::getManagedKeyAllowableValues();
        if (!is_null($this->container['managed_key']) && !in_array($this->container['managed_key'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'managed_key', must be one of '%s'",
                $this->container['managed_key'],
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
     * @param string|null $id Repull id of this promotion on this listing (use it in `/promotions/{promotionId}`).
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
     * Gets channel
     *
     * @return string|null
     */
    public function getChannel(): ?string
    {
        return $this->container['channel'];
    }

    /**
     * Sets channel
     *
     * @param string|null $channel channel
     *
     * @return $this
     */
    public function setChannel(?string $channel): static
    {
        if (is_null($channel)) {
            throw new InvalidArgumentException('non-nullable channel cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['channel'] = $channel;

        return $this;
    }

    /**
     * Gets type
     *
     * @return \Repull\Model\PromotionType|null
     */
    public function getType(): ?\Repull\Model\PromotionType
    {
        return $this->container['type'];
    }

    /**
     * Sets type
     *
     * @param \Repull\Model\PromotionType|null $type type
     *
     * @return $this
     */
    public function setType(?\Repull\Model\PromotionType $type): static
    {
        if (is_null($type)) {
            throw new InvalidArgumentException('non-nullable type cannot be null');
        }
        $this->container['type'] = $type;

        return $this;
    }

    /**
     * Gets channel_type
     *
     * @return string|null
     */
    public function getChannelType(): ?string
    {
        return $this->container['channel_type'];
    }

    /**
     * Sets channel_type
     *
     * @param string|null $channel_type The channel’s own name, e.g. `HIGH_RATED_GUEST_DISCOUNT`, `basic`, `campaign_getaway`. Expedia: `basic`, `early_booking`, `last_minute`, `same_day`, `mobile`, `members_only`, `package`, `international`.
     *
     * @return $this
     */
    public function setChannelType(?string $channel_type): static
    {
        if (is_null($channel_type)) {
            throw new InvalidArgumentException('non-nullable channel_type cannot be null');
        }
        $this->container['channel_type'] = $channel_type;

        return $this;
    }

    /**
     * Gets external_id
     *
     * @return string|null
     */
    public function getExternalId(): ?string
    {
        return $this->container['external_id'];
    }

    /**
     * Sets external_id
     *
     * @param string|null $external_id The channel’s promotion id. Booking.com may issue a new one when a promotion is changed; the Repull `id` stays the same.
     *
     * @return $this
     */
    public function setExternalId(?string $external_id): static
    {
        if (is_null($external_id)) {
            throw new InvalidArgumentException('non-nullable external_id cannot be null');
        }
        $this->container['external_id'] = $external_id;

        return $this;
    }

    /**
     * Gets channel_property_id
     *
     * @return string|null
     */
    public function getChannelPropertyId(): ?string
    {
        return $this->container['channel_property_id'];
    }

    /**
     * Sets channel_property_id
     *
     * @param string|null $channel_property_id Airbnb listing id, or the Booking.com property (hotel id) / Expedia property id the promotion belongs to.
     *
     * @return $this
     */
    public function setChannelPropertyId(?string $channel_property_id): static
    {
        if (is_null($channel_property_id)) {
            throw new InvalidArgumentException('non-nullable channel_property_id cannot be null');
        }
        $this->container['channel_property_id'] = $channel_property_id;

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
     * @param string|null $name name
     *
     * @return $this
     */
    public function setName(?string $name): static
    {
        if (is_null($name)) {
            array_push($this->openAPINullablesSetToNull, 'name');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('name', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['name'] = $name;

        return $this;
    }

    /**
     * Gets status
     *
     * @return string|null
     */
    public function getStatus(): ?string
    {
        return $this->container['status'];
    }

    /**
     * Sets status
     *
     * @param string|null $status `eligible`: the listing qualifies but is not enrolled (Airbnb new listing promotion). `inactive`: switched off; Booking.com keeps deactivated promotions, and an Expedia promotion is paused (Expedia has no delete).
     *
     * @return $this
     */
    public function setStatus(?string $status): static
    {
        if (is_null($status)) {
            throw new InvalidArgumentException('non-nullable status cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['status'] = $status;

        return $this;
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
     * @param string|null $managed_by `channel`: created in the channel’s own tools and read-only here (Airbnb Custom promotions, Expedia contracted deals).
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
     * Gets managed_key
     *
     * @return string|null
     */
    public function getManagedKey(): ?string
    {
        return $this->container['managed_key'];
    }

    /**
     * Sets managed_key
     *
     * @param string|null $managed_key Set when it comes from the listing’s weekly or monthly discount in its pricing settings — change those instead.
     *
     * @return $this
     */
    public function setManagedKey(?string $managed_key): static
    {
        if (is_null($managed_key)) {
            array_push($this->openAPINullablesSetToNull, 'managed_key');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('managed_key', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['managed_key'] = $managed_key;

        return $this;
    }

    /**
     * Gets editable
     *
     * @return bool|null
     */
    public function getEditable(): ?bool
    {
        return $this->container['editable'];
    }

    /**
     * Sets editable
     *
     * @param bool|null $editable editable
     *
     * @return $this
     */
    public function setEditable(?bool $editable): static
    {
        if (is_null($editable)) {
            throw new InvalidArgumentException('non-nullable editable cannot be null');
        }
        $this->container['editable'] = $editable;

        return $this;
    }

    /**
     * Gets removable
     *
     * @return bool|null
     */
    public function getRemovable(): ?bool
    {
        return $this->container['removable'];
    }

    /**
     * Sets removable
     *
     * @param bool|null $removable removable
     *
     * @return $this
     */
    public function setRemovable(?bool $removable): static
    {
        if (is_null($removable)) {
            throw new InvalidArgumentException('non-nullable removable cannot be null');
        }
        $this->container['removable'] = $removable;

        return $this;
    }

    /**
     * Gets discount
     *
     * @return \Repull\Model\PromotionDiscount|null
     */
    public function getDiscount(): ?\Repull\Model\PromotionDiscount
    {
        return $this->container['discount'];
    }

    /**
     * Sets discount
     *
     * @param \Repull\Model\PromotionDiscount|null $discount discount
     *
     * @return $this
     */
    public function setDiscount(?\Repull\Model\PromotionDiscount $discount): static
    {
        if (is_null($discount)) {
            throw new InvalidArgumentException('non-nullable discount cannot be null');
        }
        $this->container['discount'] = $discount;

        return $this;
    }

    /**
     * Gets rules
     *
     * @return \Repull\Model\PromotionRules|null
     */
    public function getRules(): ?\Repull\Model\PromotionRules
    {
        return $this->container['rules'];
    }

    /**
     * Sets rules
     *
     * @param \Repull\Model\PromotionRules|null $rules rules
     *
     * @return $this
     */
    public function setRules(?\Repull\Model\PromotionRules $rules): static
    {
        if (is_null($rules)) {
            throw new InvalidArgumentException('non-nullable rules cannot be null');
        }
        $this->container['rules'] = $rules;

        return $this;
    }

    /**
     * Gets applies_to
     *
     * @return \Repull\Model\PromotionAppliesTo|null
     */
    public function getAppliesTo(): ?\Repull\Model\PromotionAppliesTo
    {
        return $this->container['applies_to'];
    }

    /**
     * Sets applies_to
     *
     * @param \Repull\Model\PromotionAppliesTo|null $applies_to applies_to
     *
     * @return $this
     */
    public function setAppliesTo(?\Repull\Model\PromotionAppliesTo $applies_to): static
    {
        if (is_null($applies_to)) {
            array_push($this->openAPINullablesSetToNull, 'applies_to');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('applies_to', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['applies_to'] = $applies_to;

        return $this;
    }

    /**
     * Gets usage
     *
     * @return \Repull\Model\PromotionUsage|null
     */
    public function getUsage(): ?\Repull\Model\PromotionUsage
    {
        return $this->container['usage'];
    }

    /**
     * Sets usage
     *
     * @param \Repull\Model\PromotionUsage|null $usage usage
     *
     * @return $this
     */
    public function setUsage(?\Repull\Model\PromotionUsage $usage): static
    {
        if (is_null($usage)) {
            array_push($this->openAPINullablesSetToNull, 'usage');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('usage', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['usage'] = $usage;

        return $this;
    }

    /**
     * Gets expires_at
     *
     * @return \DateTime|null
     */
    public function getExpiresAt(): ?\DateTime
    {
        return $this->container['expires_at'];
    }

    /**
     * Sets expires_at
     *
     * @param \DateTime|null $expires_at expires_at
     *
     * @return $this
     */
    public function setExpiresAt(?\DateTime $expires_at): static
    {
        if (is_null($expires_at)) {
            array_push($this->openAPINullablesSetToNull, 'expires_at');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('expires_at', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['expires_at'] = $expires_at;

        return $this;
    }

    /**
     * Gets synced_at
     *
     * @return \DateTime|null
     */
    public function getSyncedAt(): ?\DateTime
    {
        return $this->container['synced_at'];
    }

    /**
     * Sets synced_at
     *
     * @param \DateTime|null $synced_at synced_at
     *
     * @return $this
     */
    public function setSyncedAt(?\DateTime $synced_at): static
    {
        if (is_null($synced_at)) {
            throw new InvalidArgumentException('non-nullable synced_at cannot be null');
        }
        $this->container['synced_at'] = $synced_at;

        return $this;
    }

    /**
     * Gets blackout_dates
     *
     * @return \DateTime[]|null
     */
    public function getBlackoutDates(): ?array
    {
        return $this->container['blackout_dates'];
    }

    /**
     * Sets blackout_dates
     *
     * @param \DateTime[]|null $blackout_dates Airbnb top-rated guests and mobile-only discounts only: the dates the discount skips, sorted. Change them with `PATCH` and `blackoutDates: { add, remove }`.
     *
     * @return $this
     */
    public function setBlackoutDates(?array $blackout_dates): static
    {
        if (is_null($blackout_dates)) {
            throw new InvalidArgumentException('non-nullable blackout_dates cannot be null');
        }
        $this->container['blackout_dates'] = $blackout_dates;

        return $this;
    }

    /**
     * Gets blackout_quota
     *
     * @return \Repull\Model\PromotionBlackoutQuotaInner[]|null
     */
    public function getBlackoutQuota(): ?array
    {
        return $this->container['blackout_quota'];
    }

    /**
     * Sets blackout_quota
     *
     * @param \Repull\Model\PromotionBlackoutQuotaInner[]|null $blackout_quota With `blackoutDates`: Airbnb’s quota of 30 dates per calendar year, for this year and the next two.
     *
     * @return $this
     */
    public function setBlackoutQuota(?array $blackout_quota): static
    {
        if (is_null($blackout_quota)) {
            throw new InvalidArgumentException('non-nullable blackout_quota cannot be null');
        }
        $this->container['blackout_quota'] = $blackout_quota;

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


