<?php
/**
 * PromotionRules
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
 * PromotionRules Class Doc Comment
 *
 * @description Which rules a type supports depends on the channel — see the catalog.
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class PromotionRules implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'PromotionRules';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'campaign' => 'string',
        'audience' => 'string',
        'stay_window' => '\Repull\Model\PromotionRulesStayWindow',
        'booking_window' => '\Repull\Model\PromotionRulesBookingWindow',
        'last_minute' => '\Repull\Model\PromotionRulesLastMinute',
        'early_booker_days' => 'int',
        'min_nights' => 'int',
        'max_nights' => 'int',
        'member_tiers' => '\Repull\Model\PromotionRulesMemberTiers',
        'non_refundable' => 'bool',
        'blackout_dates' => '\DateTime[]',
        'blackout_dates_quota' => '\Repull\Model\PromotionRulesBlackoutDatesQuota'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'campaign' => null,
        'audience' => null,
        'stay_window' => null,
        'booking_window' => null,
        'last_minute' => null,
        'early_booker_days' => null,
        'min_nights' => null,
        'max_nights' => null,
        'member_tiers' => null,
        'non_refundable' => null,
        'blackout_dates' => 'date',
        'blackout_dates_quota' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'campaign' => false,
        'audience' => false,
        'stay_window' => false,
        'booking_window' => false,
        'last_minute' => false,
        'early_booker_days' => false,
        'min_nights' => false,
        'max_nights' => false,
        'member_tiers' => false,
        'non_refundable' => false,
        'blackout_dates' => false,
        'blackout_dates_quota' => false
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
        'campaign' => 'campaign',
        'audience' => 'audience',
        'stay_window' => 'stayWindow',
        'booking_window' => 'bookingWindow',
        'last_minute' => 'lastMinute',
        'early_booker_days' => 'earlyBookerDays',
        'min_nights' => 'minNights',
        'max_nights' => 'maxNights',
        'member_tiers' => 'memberTiers',
        'non_refundable' => 'nonRefundable',
        'blackout_dates' => 'blackoutDates',
        'blackout_dates_quota' => 'blackoutDatesQuota'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'campaign' => 'setCampaign',
        'audience' => 'setAudience',
        'stay_window' => 'setStayWindow',
        'booking_window' => 'setBookingWindow',
        'last_minute' => 'setLastMinute',
        'early_booker_days' => 'setEarlyBookerDays',
        'min_nights' => 'setMinNights',
        'max_nights' => 'setMaxNights',
        'member_tiers' => 'setMemberTiers',
        'non_refundable' => 'setNonRefundable',
        'blackout_dates' => 'setBlackoutDates',
        'blackout_dates_quota' => 'setBlackoutDatesQuota'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'campaign' => 'getCampaign',
        'audience' => 'getAudience',
        'stay_window' => 'getStayWindow',
        'booking_window' => 'getBookingWindow',
        'last_minute' => 'getLastMinute',
        'early_booker_days' => 'getEarlyBookerDays',
        'min_nights' => 'getMinNights',
        'max_nights' => 'getMaxNights',
        'member_tiers' => 'getMemberTiers',
        'non_refundable' => 'getNonRefundable',
        'blackout_dates' => 'getBlackoutDates',
        'blackout_dates_quota' => 'getBlackoutDatesQuota'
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
        $this->setIfExists('campaign', $data ?? [], null);
        $this->setIfExists('audience', $data ?? [], null);
        $this->setIfExists('stay_window', $data ?? [], null);
        $this->setIfExists('booking_window', $data ?? [], null);
        $this->setIfExists('last_minute', $data ?? [], null);
        $this->setIfExists('early_booker_days', $data ?? [], null);
        $this->setIfExists('min_nights', $data ?? [], null);
        $this->setIfExists('max_nights', $data ?? [], null);
        $this->setIfExists('member_tiers', $data ?? [], null);
        $this->setIfExists('non_refundable', $data ?? [], null);
        $this->setIfExists('blackout_dates', $data ?? [], null);
        $this->setIfExists('blackout_dates_quota', $data ?? [], null);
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

        if (!is_null($this->container['early_booker_days']) && ($this->container['early_booker_days'] > 500)) {
            $invalidProperties[] = "invalid value for 'early_booker_days', must be smaller than or equal to 500.";
        }

        if (!is_null($this->container['early_booker_days']) && ($this->container['early_booker_days'] < 1)) {
            $invalidProperties[] = "invalid value for 'early_booker_days', must be bigger than or equal to 1.";
        }

        if (!is_null($this->container['min_nights']) && ($this->container['min_nights'] > 30)) {
            $invalidProperties[] = "invalid value for 'min_nights', must be smaller than or equal to 30.";
        }

        if (!is_null($this->container['min_nights']) && ($this->container['min_nights'] < 0)) {
            $invalidProperties[] = "invalid value for 'min_nights', must be bigger than or equal to 0.";
        }

        if (!is_null($this->container['max_nights']) && ($this->container['max_nights'] > 28)) {
            $invalidProperties[] = "invalid value for 'max_nights', must be smaller than or equal to 28.";
        }

        if (!is_null($this->container['max_nights']) && ($this->container['max_nights'] < 1)) {
            $invalidProperties[] = "invalid value for 'max_nights', must be bigger than or equal to 1.";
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
     * Gets campaign
     *
     * @return string|null
     */
    public function getCampaign(): ?string
    {
        return $this->container['campaign'];
    }

    /**
     * Sets campaign
     *
     * @param string|null $campaign Booking.com campaigns: `black_friday`, `getaway`, `late_escape`, `early_year`.
     *
     * @return $this
     */
    public function setCampaign(?string $campaign): static
    {
        if (is_null($campaign)) {
            throw new InvalidArgumentException('non-nullable campaign cannot be null');
        }
        $this->container['campaign'] = $campaign;

        return $this;
    }

    /**
     * Gets audience
     *
     * @return string|null
     */
    public function getAudience(): ?string
    {
        return $this->container['audience'];
    }

    /**
     * Sets audience
     *
     * @param string|null $audience `public`, `subscribers` (members only, at least 10%; on Expedia a `deal` with it is the member-only deal), `app`, `all` (app and mobile web), `packages` (Expedia: travellers booking the stay in a package with a flight or car), or a country id from the catalog (e.g. `united_kingdom_pos`).
     *
     * @return $this
     */
    public function setAudience(?string $audience): static
    {
        if (is_null($audience)) {
            throw new InvalidArgumentException('non-nullable audience cannot be null');
        }
        $this->container['audience'] = $audience;

        return $this;
    }

    /**
     * Gets stay_window
     *
     * @return \Repull\Model\PromotionRulesStayWindow|null
     */
    public function getStayWindow(): ?\Repull\Model\PromotionRulesStayWindow
    {
        return $this->container['stay_window'];
    }

    /**
     * Sets stay_window
     *
     * @param \Repull\Model\PromotionRulesStayWindow|null $stay_window stay_window
     *
     * @return $this
     */
    public function setStayWindow(?\Repull\Model\PromotionRulesStayWindow $stay_window): static
    {
        if (is_null($stay_window)) {
            throw new InvalidArgumentException('non-nullable stay_window cannot be null');
        }
        $this->container['stay_window'] = $stay_window;

        return $this;
    }

    /**
     * Gets booking_window
     *
     * @return \Repull\Model\PromotionRulesBookingWindow|null
     */
    public function getBookingWindow(): ?\Repull\Model\PromotionRulesBookingWindow
    {
        return $this->container['booking_window'];
    }

    /**
     * Sets booking_window
     *
     * @param \Repull\Model\PromotionRulesBookingWindow|null $booking_window booking_window
     *
     * @return $this
     */
    public function setBookingWindow(?\Repull\Model\PromotionRulesBookingWindow $booking_window): static
    {
        if (is_null($booking_window)) {
            throw new InvalidArgumentException('non-nullable booking_window cannot be null');
        }
        $this->container['booking_window'] = $booking_window;

        return $this;
    }

    /**
     * Gets last_minute
     *
     * @return \Repull\Model\PromotionRulesLastMinute|null
     */
    public function getLastMinute(): ?\Repull\Model\PromotionRulesLastMinute
    {
        return $this->container['last_minute'];
    }

    /**
     * Sets last_minute
     *
     * @param \Repull\Model\PromotionRulesLastMinute|null $last_minute last_minute
     *
     * @return $this
     */
    public function setLastMinute(?\Repull\Model\PromotionRulesLastMinute $last_minute): static
    {
        if (is_null($last_minute)) {
            throw new InvalidArgumentException('non-nullable last_minute cannot be null');
        }
        $this->container['last_minute'] = $last_minute;

        return $this;
    }

    /**
     * Gets early_booker_days
     *
     * @return int|null
     */
    public function getEarlyBookerDays(): ?int
    {
        return $this->container['early_booker_days'];
    }

    /**
     * Sets early_booker_days
     *
     * @param int|null $early_booker_days Bookings made at least this many days before arrival. Expedia: 31–500 (1–30 is a `last_minute` deal).
     *
     * @return $this
     */
    public function setEarlyBookerDays(?int $early_booker_days): static
    {
        if (is_null($early_booker_days)) {
            throw new InvalidArgumentException('non-nullable early_booker_days cannot be null');
        }

        if (($early_booker_days > 500)) {
            throw new InvalidArgumentException('invalid value for $early_booker_days when calling PromotionRules., must be smaller than or equal to 500.');
        }
        if (($early_booker_days < 1)) {
            throw new InvalidArgumentException('invalid value for $early_booker_days when calling PromotionRules., must be bigger than or equal to 1.');
        }

        $this->container['early_booker_days'] = $early_booker_days;

        return $this;
    }

    /**
     * Gets min_nights
     *
     * @return int|null
     */
    public function getMinNights(): ?int
    {
        return $this->container['min_nights'];
    }

    /**
     * Sets min_nights
     *
     * @param int|null $min_nights Minimum nights. Expedia: 1–28.
     *
     * @return $this
     */
    public function setMinNights(?int $min_nights): static
    {
        if (is_null($min_nights)) {
            throw new InvalidArgumentException('non-nullable min_nights cannot be null');
        }

        if (($min_nights > 30)) {
            throw new InvalidArgumentException('invalid value for $min_nights when calling PromotionRules., must be smaller than or equal to 30.');
        }
        if (($min_nights < 0)) {
            throw new InvalidArgumentException('invalid value for $min_nights when calling PromotionRules., must be bigger than or equal to 0.');
        }

        $this->container['min_nights'] = $min_nights;

        return $this;
    }

    /**
     * Gets max_nights
     *
     * @return int|null
     */
    public function getMaxNights(): ?int
    {
        return $this->container['max_nights'];
    }

    /**
     * Sets max_nights
     *
     * @param int|null $max_nights Expedia only: maximum nights (1–28). Absent when the promotion has no maximum.
     *
     * @return $this
     */
    public function setMaxNights(?int $max_nights): static
    {
        if (is_null($max_nights)) {
            throw new InvalidArgumentException('non-nullable max_nights cannot be null');
        }

        if (($max_nights > 28)) {
            throw new InvalidArgumentException('invalid value for $max_nights when calling PromotionRules., must be smaller than or equal to 28.');
        }
        if (($max_nights < 1)) {
            throw new InvalidArgumentException('invalid value for $max_nights when calling PromotionRules., must be bigger than or equal to 1.');
        }

        $this->container['max_nights'] = $max_nights;

        return $this;
    }

    /**
     * Gets member_tiers
     *
     * @return \Repull\Model\PromotionRulesMemberTiers|null
     */
    public function getMemberTiers(): ?\Repull\Model\PromotionRulesMemberTiers
    {
        return $this->container['member_tiers'];
    }

    /**
     * Sets member_tiers
     *
     * @param \Repull\Model\PromotionRulesMemberTiers|null $member_tiers member_tiers
     *
     * @return $this
     */
    public function setMemberTiers(?\Repull\Model\PromotionRulesMemberTiers $member_tiers): static
    {
        if (is_null($member_tiers)) {
            throw new InvalidArgumentException('non-nullable member_tiers cannot be null');
        }
        $this->container['member_tiers'] = $member_tiers;

        return $this;
    }

    /**
     * Gets non_refundable
     *
     * @return bool|null
     */
    public function getNonRefundable(): ?bool
    {
        return $this->container['non_refundable'];
    }

    /**
     * Sets non_refundable
     *
     * @param bool|null $non_refundable non_refundable
     *
     * @return $this
     */
    public function setNonRefundable(?bool $non_refundable): static
    {
        if (is_null($non_refundable)) {
            throw new InvalidArgumentException('non-nullable non_refundable cannot be null');
        }
        $this->container['non_refundable'] = $non_refundable;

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
     * @param \DateTime[]|null $blackout_dates Airbnb top-rated guests and mobile-only discounts, as read (prefer the promotion’s top-level `blackoutDates`). Not taken on create — set them with `PATCH` and `blackoutDates: { add, remove }`.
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
     * Gets blackout_dates_quota
     *
     * @return \Repull\Model\PromotionRulesBlackoutDatesQuota|null
     */
    public function getBlackoutDatesQuota(): ?\Repull\Model\PromotionRulesBlackoutDatesQuota
    {
        return $this->container['blackout_dates_quota'];
    }

    /**
     * Sets blackout_dates_quota
     *
     * @param \Repull\Model\PromotionRulesBlackoutDatesQuota|null $blackout_dates_quota blackout_dates_quota
     *
     * @return $this
     */
    public function setBlackoutDatesQuota(?\Repull\Model\PromotionRulesBlackoutDatesQuota $blackout_dates_quota): static
    {
        if (is_null($blackout_dates_quota)) {
            throw new InvalidArgumentException('non-nullable blackout_dates_quota cannot be null');
        }
        $this->container['blackout_dates_quota'] = $blackout_dates_quota;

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


