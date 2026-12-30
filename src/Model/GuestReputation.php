<?php
/**
 * GuestReputation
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
 * GuestReputation Class Doc Comment
 *
 * @description What the channel says about the guest. &#x60;channel&#x60; says which fields apply. **Airbnb** (&#x60;channel: \&quot;airbnb\&quot;&#x60;): from Airbnb&#39;s reservation data (&#x60;guest_reputation&#x60;, &#x60;guest_joined_at&#x60;, &#x60;is_guest_verified&#x60;) — &#x60;verified&#x60;, &#x60;reviewScore&#x60;, &#x60;reviewCount&#x60;, &#x60;categoryRatings&#x60;. **Booking.com** (&#x60;channel: \&quot;booking\&quot;&#x60;): from the guest&#39;s Request to Book (&#x60;guestInfo&#x60;) — &#x60;emailVerified&#x60;, &#x60;phoneVerified&#x60;, &#x60;completedStays&#x60;, &#x60;hasNoShow&#x60;, &#x60;hasPastMisconduct&#x60;, &#x60;domestic&#x60;, &#x60;stayedWithHostBefore&#x60;; Booking.com sends no reviews. &#x60;joinedAt&#x60; and &#x60;observedAt&#x60; apply to both. A signal the channel did not give is &#x60;null&#x60;. Never contains the guest&#39;s email address or phone number.
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class GuestReputation implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'GuestReputation';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'channel' => 'string',
        'verified' => 'bool',
        'review_score' => 'float',
        'review_count' => 'int',
        'category_ratings' => '\Repull\Model\GuestReputationCategoryRatingsInner[]',
        'email_verified' => 'bool',
        'phone_verified' => 'bool',
        'completed_stays' => 'string',
        'has_no_show' => 'bool',
        'has_past_misconduct' => 'bool',
        'domestic' => 'bool',
        'stayed_with_host_before' => 'bool',
        'joined_at' => 'string',
        'observed_at' => '\DateTime'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'channel' => null,
        'verified' => null,
        'review_score' => null,
        'review_count' => null,
        'category_ratings' => null,
        'email_verified' => null,
        'phone_verified' => null,
        'completed_stays' => null,
        'has_no_show' => null,
        'has_past_misconduct' => null,
        'domestic' => null,
        'stayed_with_host_before' => null,
        'joined_at' => null,
        'observed_at' => 'date-time'
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'channel' => false,
        'verified' => true,
        'review_score' => true,
        'review_count' => false,
        'category_ratings' => false,
        'email_verified' => true,
        'phone_verified' => true,
        'completed_stays' => true,
        'has_no_show' => true,
        'has_past_misconduct' => true,
        'domestic' => true,
        'stayed_with_host_before' => true,
        'joined_at' => true,
        'observed_at' => true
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
        'channel' => 'channel',
        'verified' => 'verified',
        'review_score' => 'reviewScore',
        'review_count' => 'reviewCount',
        'category_ratings' => 'categoryRatings',
        'email_verified' => 'emailVerified',
        'phone_verified' => 'phoneVerified',
        'completed_stays' => 'completedStays',
        'has_no_show' => 'hasNoShow',
        'has_past_misconduct' => 'hasPastMisconduct',
        'domestic' => 'domestic',
        'stayed_with_host_before' => 'stayedWithHostBefore',
        'joined_at' => 'joinedAt',
        'observed_at' => 'observedAt'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'channel' => 'setChannel',
        'verified' => 'setVerified',
        'review_score' => 'setReviewScore',
        'review_count' => 'setReviewCount',
        'category_ratings' => 'setCategoryRatings',
        'email_verified' => 'setEmailVerified',
        'phone_verified' => 'setPhoneVerified',
        'completed_stays' => 'setCompletedStays',
        'has_no_show' => 'setHasNoShow',
        'has_past_misconduct' => 'setHasPastMisconduct',
        'domestic' => 'setDomestic',
        'stayed_with_host_before' => 'setStayedWithHostBefore',
        'joined_at' => 'setJoinedAt',
        'observed_at' => 'setObservedAt'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'channel' => 'getChannel',
        'verified' => 'getVerified',
        'review_score' => 'getReviewScore',
        'review_count' => 'getReviewCount',
        'category_ratings' => 'getCategoryRatings',
        'email_verified' => 'getEmailVerified',
        'phone_verified' => 'getPhoneVerified',
        'completed_stays' => 'getCompletedStays',
        'has_no_show' => 'getHasNoShow',
        'has_past_misconduct' => 'getHasPastMisconduct',
        'domestic' => 'getDomestic',
        'stayed_with_host_before' => 'getStayedWithHostBefore',
        'joined_at' => 'getJoinedAt',
        'observed_at' => 'getObservedAt'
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
        $this->setIfExists('channel', $data ?? [], null);
        $this->setIfExists('verified', $data ?? [], null);
        $this->setIfExists('review_score', $data ?? [], null);
        $this->setIfExists('review_count', $data ?? [], null);
        $this->setIfExists('category_ratings', $data ?? [], null);
        $this->setIfExists('email_verified', $data ?? [], null);
        $this->setIfExists('phone_verified', $data ?? [], null);
        $this->setIfExists('completed_stays', $data ?? [], null);
        $this->setIfExists('has_no_show', $data ?? [], null);
        $this->setIfExists('has_past_misconduct', $data ?? [], null);
        $this->setIfExists('domestic', $data ?? [], null);
        $this->setIfExists('stayed_with_host_before', $data ?? [], null);
        $this->setIfExists('joined_at', $data ?? [], null);
        $this->setIfExists('observed_at', $data ?? [], null);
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
     * Gets verified
     *
     * @return bool|null
     */
    public function getVerified(): ?bool
    {
        return $this->container['verified'];
    }

    /**
     * Sets verified
     *
     * @param bool|null $verified Airbnb only: Airbnb's `is_guest_verified`; `null` when Airbnb did not say.
     *
     * @return $this
     */
    public function setVerified(?bool $verified): static
    {
        if (is_null($verified)) {
            array_push($this->openAPINullablesSetToNull, 'verified');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('verified', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['verified'] = $verified;

        return $this;
    }

    /**
     * Gets review_score
     *
     * @return float|null
     */
    public function getReviewScore(): ?float
    {
        return $this->container['review_score'];
    }

    /**
     * Sets review_score
     *
     * @param float|null $review_score Airbnb only: average of the category ratings (1–5). `null` when the guest has no ratings.
     *
     * @return $this
     */
    public function setReviewScore(?float $review_score): static
    {
        if (is_null($review_score)) {
            array_push($this->openAPINullablesSetToNull, 'review_score');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('review_score', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['review_score'] = $review_score;

        return $this;
    }

    /**
     * Gets review_count
     *
     * @return int|null
     */
    public function getReviewCount(): ?int
    {
        return $this->container['review_count'];
    }

    /**
     * Sets review_count
     *
     * @param int|null $review_count Airbnb only: reviews the guest received as the primary booker. `0` when Airbnb reports none.
     *
     * @return $this
     */
    public function setReviewCount(?int $review_count): static
    {
        if (is_null($review_count)) {
            throw new InvalidArgumentException('non-nullable review_count cannot be null');
        }
        $this->container['review_count'] = $review_count;

        return $this;
    }

    /**
     * Gets category_ratings
     *
     * @return \Repull\Model\GuestReputationCategoryRatingsInner[]|null
     */
    public function getCategoryRatings(): ?array
    {
        return $this->container['category_ratings'];
    }

    /**
     * Sets category_ratings
     *
     * @param \Repull\Model\GuestReputationCategoryRatingsInner[]|null $category_ratings Airbnb only.
     *
     * @return $this
     */
    public function setCategoryRatings(?array $category_ratings): static
    {
        if (is_null($category_ratings)) {
            throw new InvalidArgumentException('non-nullable category_ratings cannot be null');
        }
        $this->container['category_ratings'] = $category_ratings;

        return $this;
    }

    /**
     * Gets email_verified
     *
     * @return bool|null
     */
    public function getEmailVerified(): ?bool
    {
        return $this->container['email_verified'];
    }

    /**
     * Sets email_verified
     *
     * @param bool|null $email_verified Booking.com only: the guest verified their email address with Booking.com.
     *
     * @return $this
     */
    public function setEmailVerified(?bool $email_verified): static
    {
        if (is_null($email_verified)) {
            array_push($this->openAPINullablesSetToNull, 'email_verified');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('email_verified', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['email_verified'] = $email_verified;

        return $this;
    }

    /**
     * Gets phone_verified
     *
     * @return bool|null
     */
    public function getPhoneVerified(): ?bool
    {
        return $this->container['phone_verified'];
    }

    /**
     * Sets phone_verified
     *
     * @param bool|null $phone_verified Booking.com only: the guest verified their phone number with Booking.com.
     *
     * @return $this
     */
    public function setPhoneVerified(?bool $phone_verified): static
    {
        if (is_null($phone_verified)) {
            array_push($this->openAPINullablesSetToNull, 'phone_verified');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('phone_verified', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['phone_verified'] = $phone_verified;

        return $this;
    }

    /**
     * Gets completed_stays
     *
     * @return string|null
     */
    public function getCompletedStays(): ?string
    {
        return $this->container['completed_stays'];
    }

    /**
     * Sets completed_stays
     *
     * @param string|null $completed_stays Booking.com only: completed stays on Booking.com, as Booking.com states it. `\"5+\"` means at least five; `null` when Booking.com gives no count.
     *
     * @return $this
     */
    public function setCompletedStays(?string $completed_stays): static
    {
        if (is_null($completed_stays)) {
            array_push($this->openAPINullablesSetToNull, 'completed_stays');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('completed_stays', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['completed_stays'] = $completed_stays;

        return $this;
    }

    /**
     * Gets has_no_show
     *
     * @return bool|null
     */
    public function getHasNoShow(): ?bool
    {
        return $this->container['has_no_show'];
    }

    /**
     * Sets has_no_show
     *
     * @param bool|null $has_no_show Booking.com only: the guest has a no-show on record.
     *
     * @return $this
     */
    public function setHasNoShow(?bool $has_no_show): static
    {
        if (is_null($has_no_show)) {
            array_push($this->openAPINullablesSetToNull, 'has_no_show');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('has_no_show', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['has_no_show'] = $has_no_show;

        return $this;
    }

    /**
     * Gets has_past_misconduct
     *
     * @return bool|null
     */
    public function getHasPastMisconduct(): ?bool
    {
        return $this->container['has_past_misconduct'];
    }

    /**
     * Sets has_past_misconduct
     *
     * @param bool|null $has_past_misconduct Booking.com only: the guest has past misconduct on record.
     *
     * @return $this
     */
    public function setHasPastMisconduct(?bool $has_past_misconduct): static
    {
        if (is_null($has_past_misconduct)) {
            array_push($this->openAPINullablesSetToNull, 'has_past_misconduct');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('has_past_misconduct', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['has_past_misconduct'] = $has_past_misconduct;

        return $this;
    }

    /**
     * Gets domestic
     *
     * @return bool|null
     */
    public function getDomestic(): ?bool
    {
        return $this->container['domestic'];
    }

    /**
     * Sets domestic
     *
     * @param bool|null $domestic Booking.com only: the guest lives in the property's country.
     *
     * @return $this
     */
    public function setDomestic(?bool $domestic): static
    {
        if (is_null($domestic)) {
            array_push($this->openAPINullablesSetToNull, 'domestic');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('domestic', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['domestic'] = $domestic;

        return $this;
    }

    /**
     * Gets stayed_with_host_before
     *
     * @return bool|null
     */
    public function getStayedWithHostBefore(): ?bool
    {
        return $this->container['stayed_with_host_before'];
    }

    /**
     * Sets stayed_with_host_before
     *
     * @param bool|null $stayed_with_host_before Booking.com only: the guest stayed with you before (Booking.com's `hasStayWithPartnerBefore`).
     *
     * @return $this
     */
    public function setStayedWithHostBefore(?bool $stayed_with_host_before): static
    {
        if (is_null($stayed_with_host_before)) {
            array_push($this->openAPINullablesSetToNull, 'stayed_with_host_before');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('stayed_with_host_before', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['stayed_with_host_before'] = $stayed_with_host_before;

        return $this;
    }

    /**
     * Gets joined_at
     *
     * @return string|null
     */
    public function getJoinedAt(): ?string
    {
        return $this->container['joined_at'];
    }

    /**
     * Sets joined_at
     *
     * @param string|null $joined_at When the guest joined the channel: year and month on Airbnb (`2021-04`), the year on Booking.com (`2018`).
     *
     * @return $this
     */
    public function setJoinedAt(?string $joined_at): static
    {
        if (is_null($joined_at)) {
            array_push($this->openAPINullablesSetToNull, 'joined_at');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('joined_at', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['joined_at'] = $joined_at;

        return $this;
    }

    /**
     * Gets observed_at
     *
     * @return \DateTime|null
     */
    public function getObservedAt(): ?\DateTime
    {
        return $this->container['observed_at'];
    }

    /**
     * Sets observed_at
     *
     * @param \DateTime|null $observed_at When Repull read it from Airbnb; on Booking.com, when Booking.com last updated the request.
     *
     * @return $this
     */
    public function setObservedAt(?\DateTime $observed_at): static
    {
        if (is_null($observed_at)) {
            array_push($this->openAPINullablesSetToNull, 'observed_at');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('observed_at', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['observed_at'] = $observed_at;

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


