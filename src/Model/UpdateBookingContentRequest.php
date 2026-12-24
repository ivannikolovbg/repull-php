<?php
/**
 * UpdateBookingContentRequest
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
 * UpdateBookingContentRequest Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class UpdateBookingContentRequest implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'update_booking_content_request';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'type' => 'string',
        'property_id' => 'string',
        'room_id' => 'string',
        'text' => 'string',
        'language' => 'string',
        'facilities' => 'array<string,mixed>[]',
        'photos' => '\Repull\Model\UpdateBookingContentRequestPhotosInner[]',
        'photo_ids' => 'string[]',
        'settings' => 'array<string,mixed>',
        'policy_code' => 'int',
        'policy_id' => 'string',
        'prepayment_required' => 'bool',
        'variant_id' => 'int',
        'content_data' => '\Repull\Model\UpdateBookingContentRequestContentDataInner[]',
        'methods' => 'array<string,mixed>[]',
        'contacts' => 'array<string,mixed>[]'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'type' => null,
        'property_id' => null,
        'room_id' => null,
        'text' => null,
        'language' => null,
        'facilities' => null,
        'photos' => null,
        'photo_ids' => null,
        'settings' => null,
        'policy_code' => null,
        'policy_id' => null,
        'prepayment_required' => null,
        'variant_id' => null,
        'content_data' => null,
        'methods' => null,
        'contacts' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'type' => false,
        'property_id' => false,
        'room_id' => false,
        'text' => false,
        'language' => false,
        'facilities' => false,
        'photos' => false,
        'photo_ids' => false,
        'settings' => false,
        'policy_code' => false,
        'policy_id' => false,
        'prepayment_required' => false,
        'variant_id' => false,
        'content_data' => false,
        'methods' => false,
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
        'type' => 'type',
        'property_id' => 'property_id',
        'room_id' => 'room_id',
        'text' => 'text',
        'language' => 'language',
        'facilities' => 'facilities',
        'photos' => 'photos',
        'photo_ids' => 'photo_ids',
        'settings' => 'settings',
        'policy_code' => 'policyCode',
        'policy_id' => 'policyId',
        'prepayment_required' => 'prepaymentRequired',
        'variant_id' => 'variantId',
        'content_data' => 'contentData',
        'methods' => 'methods',
        'contacts' => 'contacts'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'type' => 'setType',
        'property_id' => 'setPropertyId',
        'room_id' => 'setRoomId',
        'text' => 'setText',
        'language' => 'setLanguage',
        'facilities' => 'setFacilities',
        'photos' => 'setPhotos',
        'photo_ids' => 'setPhotoIds',
        'settings' => 'setSettings',
        'policy_code' => 'setPolicyCode',
        'policy_id' => 'setPolicyId',
        'prepayment_required' => 'setPrepaymentRequired',
        'variant_id' => 'setVariantId',
        'content_data' => 'setContentData',
        'methods' => 'setMethods',
        'contacts' => 'setContacts'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'type' => 'getType',
        'property_id' => 'getPropertyId',
        'room_id' => 'getRoomId',
        'text' => 'getText',
        'language' => 'getLanguage',
        'facilities' => 'getFacilities',
        'photos' => 'getPhotos',
        'photo_ids' => 'getPhotoIds',
        'settings' => 'getSettings',
        'policy_code' => 'getPolicyCode',
        'policy_id' => 'getPolicyId',
        'prepayment_required' => 'getPrepaymentRequired',
        'variant_id' => 'getVariantId',
        'content_data' => 'getContentData',
        'methods' => 'getMethods',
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

    public const TYPE_PHOTOS = 'photos';
    public const TYPE_FACILITIES = 'facilities';
    public const TYPE_DESCRIPTION = 'description';
    public const TYPE_SETTINGS = 'settings';
    public const TYPE_POLICIES = 'policies';
    public const TYPE_LICENCES = 'licences';
    public const TYPE_CHECKIN_METHODS = 'checkin_methods';
    public const TYPE_CONTACTS = 'contacts';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getTypeAllowableValues()
    {
        return [
            self::TYPE_PHOTOS,
            self::TYPE_FACILITIES,
            self::TYPE_DESCRIPTION,
            self::TYPE_SETTINGS,
            self::TYPE_POLICIES,
            self::TYPE_LICENCES,
            self::TYPE_CHECKIN_METHODS,
            self::TYPE_CONTACTS,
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
        $this->setIfExists('type', $data ?? [], null);
        $this->setIfExists('property_id', $data ?? [], null);
        $this->setIfExists('room_id', $data ?? [], null);
        $this->setIfExists('text', $data ?? [], null);
        $this->setIfExists('language', $data ?? [], null);
        $this->setIfExists('facilities', $data ?? [], null);
        $this->setIfExists('photos', $data ?? [], null);
        $this->setIfExists('photo_ids', $data ?? [], null);
        $this->setIfExists('settings', $data ?? [], null);
        $this->setIfExists('policy_code', $data ?? [], null);
        $this->setIfExists('policy_id', $data ?? [], null);
        $this->setIfExists('prepayment_required', $data ?? [], null);
        $this->setIfExists('variant_id', $data ?? [], null);
        $this->setIfExists('content_data', $data ?? [], null);
        $this->setIfExists('methods', $data ?? [], null);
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

        if ($this->container['type'] === null) {
            $invalidProperties[] = "'type' can't be null";
        }
        $allowedValues = self::getTypeAllowableValues();
        if (!is_null($this->container['type']) && !in_array($this->container['type'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'type', must be one of '%s'",
                $this->container['type'],
                implode("', '", $allowedValues)
            );
        }

        if ($this->container['property_id'] === null) {
            $invalidProperties[] = "'property_id' can't be null";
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
     * Gets type
     *
     * @return string
     */
    public function getType(): string
    {
        return $this->container['type'];
    }

    /**
     * Sets type
     *
     * @param string $type type
     *
     * @return $this
     */
    public function setType(string $type): static
    {
        if (is_null($type)) {
            throw new InvalidArgumentException('non-nullable type cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['type'] = $type;

        return $this;
    }

    /**
     * Gets property_id
     *
     * @return string
     */
    public function getPropertyId(): string
    {
        return $this->container['property_id'];
    }

    /**
     * Sets property_id
     *
     * @param string $property_id Booking.com property id.
     *
     * @return $this
     */
    public function setPropertyId(string $property_id): static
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
     * @return string|null
     */
    public function getRoomId(): ?string
    {
        return $this->container['room_id'];
    }

    /**
     * Sets room_id
     *
     * @param string|null $room_id A Booking.com room id, for `facilities`, `photos` (gallery) and `licences`.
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
     * Gets text
     *
     * @return string|null
     */
    public function getText(): ?string
    {
        return $this->container['text'];
    }

    /**
     * Sets text
     *
     * @param string|null $text `description`: the property description, up to 65,535 characters.
     *
     * @return $this
     */
    public function setText(?string $text): static
    {
        if (is_null($text)) {
            throw new InvalidArgumentException('non-nullable text cannot be null');
        }
        $this->container['text'] = $text;

        return $this;
    }

    /**
     * Gets language
     *
     * @return string|null
     */
    public function getLanguage(): ?string
    {
        return $this->container['language'];
    }

    /**
     * Sets language
     *
     * @param string|null $language `description`: language code, e.g. `en` or `es`.
     *
     * @return $this
     */
    public function setLanguage(?string $language): static
    {
        if (is_null($language)) {
            throw new InvalidArgumentException('non-nullable language cannot be null');
        }
        $this->container['language'] = $language;

        return $this;
    }

    /**
     * Gets facilities
     *
     * @return array<string,mixed>[]|null
     */
    public function getFacilities(): ?array
    {
        return $this->container['facilities'];
    }

    /**
     * Sets facilities
     *
     * @param array<string,mixed>[]|null $facilities facilities
     *
     * @return $this
     */
    public function setFacilities(?array $facilities): static
    {
        if (is_null($facilities)) {
            throw new InvalidArgumentException('non-nullable facilities cannot be null');
        }
        $this->container['facilities'] = $facilities;

        return $this;
    }

    /**
     * Gets photos
     *
     * @return \Repull\Model\UpdateBookingContentRequestPhotosInner[]|null
     */
    public function getPhotos(): ?array
    {
        return $this->container['photos'];
    }

    /**
     * Sets photos
     *
     * @param \Repull\Model\UpdateBookingContentRequestPhotosInner[]|null $photos photos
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
     * Gets photo_ids
     *
     * @return string[]|null
     */
    public function getPhotoIds(): ?array
    {
        return $this->container['photo_ids'];
    }

    /**
     * Sets photo_ids
     *
     * @param string[]|null $photo_ids photo_ids
     *
     * @return $this
     */
    public function setPhotoIds(?array $photo_ids): static
    {
        if (is_null($photo_ids)) {
            throw new InvalidArgumentException('non-nullable photo_ids cannot be null');
        }
        $this->container['photo_ids'] = $photo_ids;

        return $this;
    }

    /**
     * Gets settings
     *
     * @return array<string,mixed>|null
     */
    public function getSettings(): ?array
    {
        return $this->container['settings'];
    }

    /**
     * Sets settings
     *
     * @param array<string,mixed>|null $settings settings
     *
     * @return $this
     */
    public function setSettings(?array $settings): static
    {
        if (is_null($settings)) {
            throw new InvalidArgumentException('non-nullable settings cannot be null');
        }
        $this->container['settings'] = $settings;

        return $this;
    }

    /**
     * Gets policy_code
     *
     * @return int|null
     */
    public function getPolicyCode(): ?int
    {
        return $this->container['policy_code'];
    }

    /**
     * Sets policy_code
     *
     * @param int|null $policy_code policy_code
     *
     * @return $this
     */
    public function setPolicyCode(?int $policy_code): static
    {
        if (is_null($policy_code)) {
            throw new InvalidArgumentException('non-nullable policy_code cannot be null');
        }
        $this->container['policy_code'] = $policy_code;

        return $this;
    }

    /**
     * Gets policy_id
     *
     * @return string|null
     */
    public function getPolicyId(): ?string
    {
        return $this->container['policy_id'];
    }

    /**
     * Sets policy_id
     *
     * @param string|null $policy_id policy_id
     *
     * @return $this
     */
    public function setPolicyId(?string $policy_id): static
    {
        if (is_null($policy_id)) {
            throw new InvalidArgumentException('non-nullable policy_id cannot be null');
        }
        $this->container['policy_id'] = $policy_id;

        return $this;
    }

    /**
     * Gets prepayment_required
     *
     * @return bool|null
     */
    public function getPrepaymentRequired(): ?bool
    {
        return $this->container['prepayment_required'];
    }

    /**
     * Sets prepayment_required
     *
     * @param bool|null $prepayment_required prepayment_required
     *
     * @return $this
     */
    public function setPrepaymentRequired(?bool $prepayment_required): static
    {
        if (is_null($prepayment_required)) {
            throw new InvalidArgumentException('non-nullable prepayment_required cannot be null');
        }
        $this->container['prepayment_required'] = $prepayment_required;

        return $this;
    }

    /**
     * Gets variant_id
     *
     * @return int|null
     */
    public function getVariantId(): ?int
    {
        return $this->container['variant_id'];
    }

    /**
     * Sets variant_id
     *
     * @param int|null $variant_id variant_id
     *
     * @return $this
     */
    public function setVariantId(?int $variant_id): static
    {
        if (is_null($variant_id)) {
            throw new InvalidArgumentException('non-nullable variant_id cannot be null');
        }
        $this->container['variant_id'] = $variant_id;

        return $this;
    }

    /**
     * Gets content_data
     *
     * @return \Repull\Model\UpdateBookingContentRequestContentDataInner[]|null
     */
    public function getContentData(): ?array
    {
        return $this->container['content_data'];
    }

    /**
     * Sets content_data
     *
     * @param \Repull\Model\UpdateBookingContentRequestContentDataInner[]|null $content_data content_data
     *
     * @return $this
     */
    public function setContentData(?array $content_data): static
    {
        if (is_null($content_data)) {
            throw new InvalidArgumentException('non-nullable content_data cannot be null');
        }
        $this->container['content_data'] = $content_data;

        return $this;
    }

    /**
     * Gets methods
     *
     * @return array<string,mixed>[]|null
     */
    public function getMethods(): ?array
    {
        return $this->container['methods'];
    }

    /**
     * Sets methods
     *
     * @param array<string,mixed>[]|null $methods `checkin_methods`: [{ checkin_method }].
     *
     * @return $this
     */
    public function setMethods(?array $methods): static
    {
        if (is_null($methods)) {
            throw new InvalidArgumentException('non-nullable methods cannot be null');
        }
        $this->container['methods'] = $methods;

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
     * @param array<string,mixed>[]|null $contacts contacts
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


