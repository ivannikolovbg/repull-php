<?php
/**
 * ListingPublishStatusChannel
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
 * ListingPublishStatusChannel Class Doc Comment
 *
 * @description Sync activity for one channel. &#x60;pushStatus&#x60; says whether the last push landed; &#x60;pushError&#x60; says why it did not.
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class ListingPublishStatusChannel implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'ListingPublishStatusChannel';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'platform' => 'string',
        'push_status' => 'string',
        'push_error' => 'string',
        'last_pushed_at' => '\DateTime',
        'last_pulled_at' => '\DateTime',
        'dirty_fields' => 'string[]',
        'platform_has_changes' => 'bool',
        'publish_id' => 'string',
        'publish_started_at' => '\DateTime',
        'last_publish' => '\Repull\Model\BookingLastPublish'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'platform' => null,
        'push_status' => null,
        'push_error' => null,
        'last_pushed_at' => 'date-time',
        'last_pulled_at' => 'date-time',
        'dirty_fields' => null,
        'platform_has_changes' => null,
        'publish_id' => null,
        'publish_started_at' => 'date-time',
        'last_publish' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'platform' => false,
        'push_status' => true,
        'push_error' => true,
        'last_pushed_at' => true,
        'last_pulled_at' => true,
        'dirty_fields' => false,
        'platform_has_changes' => false,
        'publish_id' => true,
        'publish_started_at' => true,
        'last_publish' => true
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
        'platform' => 'platform',
        'push_status' => 'pushStatus',
        'push_error' => 'pushError',
        'last_pushed_at' => 'lastPushedAt',
        'last_pulled_at' => 'lastPulledAt',
        'dirty_fields' => 'dirtyFields',
        'platform_has_changes' => 'platformHasChanges',
        'publish_id' => 'publishId',
        'publish_started_at' => 'publishStartedAt',
        'last_publish' => 'lastPublish'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'platform' => 'setPlatform',
        'push_status' => 'setPushStatus',
        'push_error' => 'setPushError',
        'last_pushed_at' => 'setLastPushedAt',
        'last_pulled_at' => 'setLastPulledAt',
        'dirty_fields' => 'setDirtyFields',
        'platform_has_changes' => 'setPlatformHasChanges',
        'publish_id' => 'setPublishId',
        'publish_started_at' => 'setPublishStartedAt',
        'last_publish' => 'setLastPublish'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'platform' => 'getPlatform',
        'push_status' => 'getPushStatus',
        'push_error' => 'getPushError',
        'last_pushed_at' => 'getLastPushedAt',
        'last_pulled_at' => 'getLastPulledAt',
        'dirty_fields' => 'getDirtyFields',
        'platform_has_changes' => 'getPlatformHasChanges',
        'publish_id' => 'getPublishId',
        'publish_started_at' => 'getPublishStartedAt',
        'last_publish' => 'getLastPublish'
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

    public const PUSH_STATUS_IDLE = 'idle';
    public const PUSH_STATUS_PUSHING = 'pushing';
    public const PUSH_STATUS_SUCCESS = 'success';
    public const PUSH_STATUS_ERROR = 'error';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getPushStatusAllowableValues()
    {
        return [
            self::PUSH_STATUS_IDLE,
            self::PUSH_STATUS_PUSHING,
            self::PUSH_STATUS_SUCCESS,
            self::PUSH_STATUS_ERROR,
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
        $this->setIfExists('platform', $data ?? [], null);
        $this->setIfExists('push_status', $data ?? [], null);
        $this->setIfExists('push_error', $data ?? [], null);
        $this->setIfExists('last_pushed_at', $data ?? [], null);
        $this->setIfExists('last_pulled_at', $data ?? [], null);
        $this->setIfExists('dirty_fields', $data ?? [], null);
        $this->setIfExists('platform_has_changes', $data ?? [], null);
        $this->setIfExists('publish_id', $data ?? [], null);
        $this->setIfExists('publish_started_at', $data ?? [], null);
        $this->setIfExists('last_publish', $data ?? [], null);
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

        if ($this->container['platform'] === null) {
            $invalidProperties[] = "'platform' can't be null";
        }
        $allowedValues = self::getPushStatusAllowableValues();
        if (!is_null($this->container['push_status']) && !in_array($this->container['push_status'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'push_status', must be one of '%s'",
                $this->container['push_status'],
                implode("', '", $allowedValues)
            );
        }

        if ($this->container['push_error'] === null && !$this->isNullableSetToNull('push_error')) {
            $invalidProperties[] = "'push_error' is required";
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
     * Gets platform
     *
     * @return string
     */
    public function getPlatform(): string
    {
        return $this->container['platform'];
    }

    /**
     * Sets platform
     *
     * @param string $platform platform
     *
     * @return $this
     */
    public function setPlatform(string $platform): static
    {
        if (is_null($platform)) {
            throw new InvalidArgumentException('non-nullable platform cannot be null');
        }
        $this->container['platform'] = $platform;

        return $this;
    }

    /**
     * Gets push_status
     *
     * @return string|null
     */
    public function getPushStatus(): ?string
    {
        return $this->container['push_status'];
    }

    /**
     * Sets push_status
     *
     * @param string|null $push_status push_status
     *
     * @return $this
     */
    public function setPushStatus(?string $push_status): static
    {
        if (is_null($push_status)) {
            array_push($this->openAPINullablesSetToNull, 'push_status');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('push_status', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['push_status'] = $push_status;

        return $this;
    }

    /**
     * Gets push_error
     *
     * @return string|null
     */
    public function getPushError(): ?string
    {
        return $this->container['push_error'];
    }

    /**
     * Sets push_error
     *
     * @param string|null $push_error Why the last push failed — the channel's own reason, verbatim, sanitised for display.  This is the field to render when `pushStatus` is `error`. It carries what Airbnb or Booking.com actually objected to, which is almost always something the operator can fix in the listing content: `\"Airbnb error (400): We can't save your info yet. Links and contact info can't be shared.\"`, `\"Check-in start time must be before end time\"`, `\"property_type_group must be one of [apartments, houses, …]\"`, `\"Rate limited by provider\"`.  **Free text, not an enum.** It is written by the channel and changes without notice: show it to a human, log it, put it next to the retry button — but never parse it or branch on its contents. When a push fails for several reasons at once the reasons are joined with `; `.  `null` when the last push succeeded, and when no push has run yet — the two are told apart by `pushStatus` and `lastPushedAt`, not by this field.
     *
     * @return $this
     */
    public function setPushError(?string $push_error): static
    {
        if (is_null($push_error)) {
            array_push($this->openAPINullablesSetToNull, 'push_error');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('push_error', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['push_error'] = $push_error;

        return $this;
    }

    /**
     * Gets last_pushed_at
     *
     * @return \DateTime|null
     */
    public function getLastPushedAt(): ?\DateTime
    {
        return $this->container['last_pushed_at'];
    }

    /**
     * Sets last_pushed_at
     *
     * @param \DateTime|null $last_pushed_at last_pushed_at
     *
     * @return $this
     */
    public function setLastPushedAt(?\DateTime $last_pushed_at): static
    {
        if (is_null($last_pushed_at)) {
            array_push($this->openAPINullablesSetToNull, 'last_pushed_at');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('last_pushed_at', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['last_pushed_at'] = $last_pushed_at;

        return $this;
    }

    /**
     * Gets last_pulled_at
     *
     * @return \DateTime|null
     */
    public function getLastPulledAt(): ?\DateTime
    {
        return $this->container['last_pulled_at'];
    }

    /**
     * Sets last_pulled_at
     *
     * @param \DateTime|null $last_pulled_at last_pulled_at
     *
     * @return $this
     */
    public function setLastPulledAt(?\DateTime $last_pulled_at): static
    {
        if (is_null($last_pulled_at)) {
            array_push($this->openAPINullablesSetToNull, 'last_pulled_at');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('last_pulled_at', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['last_pulled_at'] = $last_pulled_at;

        return $this;
    }

    /**
     * Gets dirty_fields
     *
     * @return string[]|null
     */
    public function getDirtyFields(): ?array
    {
        return $this->container['dirty_fields'];
    }

    /**
     * Sets dirty_fields
     *
     * @param string[]|null $dirty_fields dirty_fields
     *
     * @return $this
     */
    public function setDirtyFields(?array $dirty_fields): static
    {
        if (is_null($dirty_fields)) {
            throw new InvalidArgumentException('non-nullable dirty_fields cannot be null');
        }
        $this->container['dirty_fields'] = $dirty_fields;

        return $this;
    }

    /**
     * Gets platform_has_changes
     *
     * @return bool|null
     */
    public function getPlatformHasChanges(): ?bool
    {
        return $this->container['platform_has_changes'];
    }

    /**
     * Sets platform_has_changes
     *
     * @param bool|null $platform_has_changes platform_has_changes
     *
     * @return $this
     */
    public function setPlatformHasChanges(?bool $platform_has_changes): static
    {
        if (is_null($platform_has_changes)) {
            throw new InvalidArgumentException('non-nullable platform_has_changes cannot be null');
        }
        $this->container['platform_has_changes'] = $platform_has_changes;

        return $this;
    }

    /**
     * Gets publish_id
     *
     * @return string|null
     */
    public function getPublishId(): ?string
    {
        return $this->container['publish_id'];
    }

    /**
     * Sets publish_id
     *
     * @param string|null $publish_id Booking.com only: the publish running now (while `pushStatus` is `pushing`) or run last.
     *
     * @return $this
     */
    public function setPublishId(?string $publish_id): static
    {
        if (is_null($publish_id)) {
            array_push($this->openAPINullablesSetToNull, 'publish_id');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('publish_id', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['publish_id'] = $publish_id;

        return $this;
    }

    /**
     * Gets publish_started_at
     *
     * @return \DateTime|null
     */
    public function getPublishStartedAt(): ?\DateTime
    {
        return $this->container['publish_started_at'];
    }

    /**
     * Sets publish_started_at
     *
     * @param \DateTime|null $publish_started_at Booking.com only: when that publish started.
     *
     * @return $this
     */
    public function setPublishStartedAt(?\DateTime $publish_started_at): static
    {
        if (is_null($publish_started_at)) {
            array_push($this->openAPINullablesSetToNull, 'publish_started_at');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('publish_started_at', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['publish_started_at'] = $publish_started_at;

        return $this;
    }

    /**
     * Gets last_publish
     *
     * @return \Repull\Model\BookingLastPublish|null
     */
    public function getLastPublish(): ?\Repull\Model\BookingLastPublish
    {
        return $this->container['last_publish'];
    }

    /**
     * Sets last_publish
     *
     * @param \Repull\Model\BookingLastPublish|null $last_publish Booking.com only: the last publish section by section. Null before the first publish that recorded one. A publish that did not finish within its time limit shows `pushStatus: \"error\"` with a `pushError` saying so.
     *
     * @return $this
     */
    public function setLastPublish(?\Repull\Model\BookingLastPublish $last_publish): static
    {
        if (is_null($last_publish)) {
            array_push($this->openAPINullablesSetToNull, 'last_publish');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('last_publish', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['last_publish'] = $last_publish;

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


