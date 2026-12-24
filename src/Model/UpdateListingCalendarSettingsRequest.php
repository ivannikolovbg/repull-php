<?php
/**
 * UpdateListingCalendarSettingsRequest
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
 * UpdateListingCalendarSettingsRequest Class Doc Comment
 *
 * @description A partial change: a setting you do not send keeps the value Airbnb holds. Unknown fields are refused with &#x60;422&#x60;.
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class UpdateListingCalendarSettingsRequest implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'update_listing_calendar_settings_request';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'default_min_nights' => 'int',
        'default_max_nights' => 'int',
        'allow_requests_above_max_nights' => 'bool',
        'advance_notice_hours' => 'int',
        'allow_requests_inside_advance_notice' => 'bool',
        'booking_window_days' => 'int',
        'allow_requests_beyond_booking_window' => 'bool',
        'preparation_nights' => 'int',
        'check_in_days' => 'int[]',
        'check_out_days' => 'int[]',
        'min_nights_by_weekday' => '\Repull\Model\UpdateListingCalendarSettingsRequestMinNightsByWeekdayInner[]'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'default_min_nights' => null,
        'default_max_nights' => null,
        'allow_requests_above_max_nights' => null,
        'advance_notice_hours' => null,
        'allow_requests_inside_advance_notice' => null,
        'booking_window_days' => null,
        'allow_requests_beyond_booking_window' => null,
        'preparation_nights' => null,
        'check_in_days' => null,
        'check_out_days' => null,
        'min_nights_by_weekday' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'default_min_nights' => false,
        'default_max_nights' => false,
        'allow_requests_above_max_nights' => false,
        'advance_notice_hours' => false,
        'allow_requests_inside_advance_notice' => false,
        'booking_window_days' => true,
        'allow_requests_beyond_booking_window' => false,
        'preparation_nights' => false,
        'check_in_days' => false,
        'check_out_days' => false,
        'min_nights_by_weekday' => false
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
        'default_min_nights' => 'defaultMinNights',
        'default_max_nights' => 'defaultMaxNights',
        'allow_requests_above_max_nights' => 'allowRequestsAboveMaxNights',
        'advance_notice_hours' => 'advanceNoticeHours',
        'allow_requests_inside_advance_notice' => 'allowRequestsInsideAdvanceNotice',
        'booking_window_days' => 'bookingWindowDays',
        'allow_requests_beyond_booking_window' => 'allowRequestsBeyondBookingWindow',
        'preparation_nights' => 'preparationNights',
        'check_in_days' => 'checkInDays',
        'check_out_days' => 'checkOutDays',
        'min_nights_by_weekday' => 'minNightsByWeekday'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'default_min_nights' => 'setDefaultMinNights',
        'default_max_nights' => 'setDefaultMaxNights',
        'allow_requests_above_max_nights' => 'setAllowRequestsAboveMaxNights',
        'advance_notice_hours' => 'setAdvanceNoticeHours',
        'allow_requests_inside_advance_notice' => 'setAllowRequestsInsideAdvanceNotice',
        'booking_window_days' => 'setBookingWindowDays',
        'allow_requests_beyond_booking_window' => 'setAllowRequestsBeyondBookingWindow',
        'preparation_nights' => 'setPreparationNights',
        'check_in_days' => 'setCheckInDays',
        'check_out_days' => 'setCheckOutDays',
        'min_nights_by_weekday' => 'setMinNightsByWeekday'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'default_min_nights' => 'getDefaultMinNights',
        'default_max_nights' => 'getDefaultMaxNights',
        'allow_requests_above_max_nights' => 'getAllowRequestsAboveMaxNights',
        'advance_notice_hours' => 'getAdvanceNoticeHours',
        'allow_requests_inside_advance_notice' => 'getAllowRequestsInsideAdvanceNotice',
        'booking_window_days' => 'getBookingWindowDays',
        'allow_requests_beyond_booking_window' => 'getAllowRequestsBeyondBookingWindow',
        'preparation_nights' => 'getPreparationNights',
        'check_in_days' => 'getCheckInDays',
        'check_out_days' => 'getCheckOutDays',
        'min_nights_by_weekday' => 'getMinNightsByWeekday'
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
        $this->setIfExists('default_min_nights', $data ?? [], null);
        $this->setIfExists('default_max_nights', $data ?? [], null);
        $this->setIfExists('allow_requests_above_max_nights', $data ?? [], null);
        $this->setIfExists('advance_notice_hours', $data ?? [], null);
        $this->setIfExists('allow_requests_inside_advance_notice', $data ?? [], null);
        $this->setIfExists('booking_window_days', $data ?? [], null);
        $this->setIfExists('allow_requests_beyond_booking_window', $data ?? [], null);
        $this->setIfExists('preparation_nights', $data ?? [], null);
        $this->setIfExists('check_in_days', $data ?? [], null);
        $this->setIfExists('check_out_days', $data ?? [], null);
        $this->setIfExists('min_nights_by_weekday', $data ?? [], null);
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

        if (!is_null($this->container['default_min_nights']) && ($this->container['default_min_nights'] > 1125)) {
            $invalidProperties[] = "invalid value for 'default_min_nights', must be smaller than or equal to 1125.";
        }

        if (!is_null($this->container['default_min_nights']) && ($this->container['default_min_nights'] < 1)) {
            $invalidProperties[] = "invalid value for 'default_min_nights', must be bigger than or equal to 1.";
        }

        if (!is_null($this->container['default_max_nights']) && ($this->container['default_max_nights'] > 1125)) {
            $invalidProperties[] = "invalid value for 'default_max_nights', must be smaller than or equal to 1125.";
        }

        if (!is_null($this->container['default_max_nights']) && ($this->container['default_max_nights'] < 1)) {
            $invalidProperties[] = "invalid value for 'default_max_nights', must be bigger than or equal to 1.";
        }

        if (!is_null($this->container['booking_window_days']) && ($this->container['booking_window_days'] > 1125)) {
            $invalidProperties[] = "invalid value for 'booking_window_days', must be smaller than or equal to 1125.";
        }

        if (!is_null($this->container['booking_window_days']) && ($this->container['booking_window_days'] < 0)) {
            $invalidProperties[] = "invalid value for 'booking_window_days', must be bigger than or equal to 0.";
        }

        if (!is_null($this->container['preparation_nights']) && ($this->container['preparation_nights'] > 2)) {
            $invalidProperties[] = "invalid value for 'preparation_nights', must be smaller than or equal to 2.";
        }

        if (!is_null($this->container['preparation_nights']) && ($this->container['preparation_nights'] < 0)) {
            $invalidProperties[] = "invalid value for 'preparation_nights', must be bigger than or equal to 0.";
        }

        if (!is_null($this->container['check_in_days']) && (count($this->container['check_in_days']) > 7)) {
            $invalidProperties[] = "invalid value for 'check_in_days', number of items must be less than or equal to 7.";
        }

        if (!is_null($this->container['check_in_days']) && (count($this->container['check_in_days']) < 1)) {
            $invalidProperties[] = "invalid value for 'check_in_days', number of items must be greater than or equal to 1.";
        }

        if (!is_null($this->container['check_out_days']) && (count($this->container['check_out_days']) > 7)) {
            $invalidProperties[] = "invalid value for 'check_out_days', number of items must be less than or equal to 7.";
        }

        if (!is_null($this->container['check_out_days']) && (count($this->container['check_out_days']) < 1)) {
            $invalidProperties[] = "invalid value for 'check_out_days', number of items must be greater than or equal to 1.";
        }

        if (!is_null($this->container['min_nights_by_weekday']) && (count($this->container['min_nights_by_weekday']) > 7)) {
            $invalidProperties[] = "invalid value for 'min_nights_by_weekday', number of items must be less than or equal to 7.";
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
     * Gets default_min_nights
     *
     * @return int|null
     */
    public function getDefaultMinNights(): ?int
    {
        return $this->container['default_min_nights'];
    }

    /**
     * Sets default_min_nights
     *
     * @param int|null $default_min_nights default_min_nights
     *
     * @return $this
     */
    public function setDefaultMinNights(?int $default_min_nights): static
    {
        if (is_null($default_min_nights)) {
            throw new InvalidArgumentException('non-nullable default_min_nights cannot be null');
        }

        if (($default_min_nights > 1125)) {
            throw new InvalidArgumentException('invalid value for $default_min_nights when calling UpdateListingCalendarSettingsRequest., must be smaller than or equal to 1125.');
        }
        if (($default_min_nights < 1)) {
            throw new InvalidArgumentException('invalid value for $default_min_nights when calling UpdateListingCalendarSettingsRequest., must be bigger than or equal to 1.');
        }

        $this->container['default_min_nights'] = $default_min_nights;

        return $this;
    }

    /**
     * Gets default_max_nights
     *
     * @return int|null
     */
    public function getDefaultMaxNights(): ?int
    {
        return $this->container['default_max_nights'];
    }

    /**
     * Sets default_max_nights
     *
     * @param int|null $default_max_nights default_max_nights
     *
     * @return $this
     */
    public function setDefaultMaxNights(?int $default_max_nights): static
    {
        if (is_null($default_max_nights)) {
            throw new InvalidArgumentException('non-nullable default_max_nights cannot be null');
        }

        if (($default_max_nights > 1125)) {
            throw new InvalidArgumentException('invalid value for $default_max_nights when calling UpdateListingCalendarSettingsRequest., must be smaller than or equal to 1125.');
        }
        if (($default_max_nights < 1)) {
            throw new InvalidArgumentException('invalid value for $default_max_nights when calling UpdateListingCalendarSettingsRequest., must be bigger than or equal to 1.');
        }

        $this->container['default_max_nights'] = $default_max_nights;

        return $this;
    }

    /**
     * Gets allow_requests_above_max_nights
     *
     * @return bool|null
     */
    public function getAllowRequestsAboveMaxNights(): ?bool
    {
        return $this->container['allow_requests_above_max_nights'];
    }

    /**
     * Sets allow_requests_above_max_nights
     *
     * @param bool|null $allow_requests_above_max_nights allow_requests_above_max_nights
     *
     * @return $this
     */
    public function setAllowRequestsAboveMaxNights(?bool $allow_requests_above_max_nights): static
    {
        if (is_null($allow_requests_above_max_nights)) {
            throw new InvalidArgumentException('non-nullable allow_requests_above_max_nights cannot be null');
        }
        $this->container['allow_requests_above_max_nights'] = $allow_requests_above_max_nights;

        return $this;
    }

    /**
     * Gets advance_notice_hours
     *
     * @return int|null
     */
    public function getAdvanceNoticeHours(): ?int
    {
        return $this->container['advance_notice_hours'];
    }

    /**
     * Sets advance_notice_hours
     *
     * @param int|null $advance_notice_hours 0-24, 48, 72 or 168.
     *
     * @return $this
     */
    public function setAdvanceNoticeHours(?int $advance_notice_hours): static
    {
        if (is_null($advance_notice_hours)) {
            throw new InvalidArgumentException('non-nullable advance_notice_hours cannot be null');
        }
        $this->container['advance_notice_hours'] = $advance_notice_hours;

        return $this;
    }

    /**
     * Gets allow_requests_inside_advance_notice
     *
     * @return bool|null
     */
    public function getAllowRequestsInsideAdvanceNotice(): ?bool
    {
        return $this->container['allow_requests_inside_advance_notice'];
    }

    /**
     * Sets allow_requests_inside_advance_notice
     *
     * @param bool|null $allow_requests_inside_advance_notice allow_requests_inside_advance_notice
     *
     * @return $this
     */
    public function setAllowRequestsInsideAdvanceNotice(?bool $allow_requests_inside_advance_notice): static
    {
        if (is_null($allow_requests_inside_advance_notice)) {
            throw new InvalidArgumentException('non-nullable allow_requests_inside_advance_notice cannot be null');
        }
        $this->container['allow_requests_inside_advance_notice'] = $allow_requests_inside_advance_notice;

        return $this;
    }

    /**
     * Gets booking_window_days
     *
     * @return int|null
     */
    public function getBookingWindowDays(): ?int
    {
        return $this->container['booking_window_days'];
    }

    /**
     * Sets booking_window_days
     *
     * @param int|null $booking_window_days `null` = no limit.
     *
     * @return $this
     */
    public function setBookingWindowDays(?int $booking_window_days): static
    {
        if (is_null($booking_window_days)) {
            array_push($this->openAPINullablesSetToNull, 'booking_window_days');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('booking_window_days', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }

        if (!is_null($booking_window_days) && ($booking_window_days > 1125)) {
            throw new InvalidArgumentException('invalid value for $booking_window_days when calling UpdateListingCalendarSettingsRequest., must be smaller than or equal to 1125.');
        }
        if (!is_null($booking_window_days) && ($booking_window_days < 0)) {
            throw new InvalidArgumentException('invalid value for $booking_window_days when calling UpdateListingCalendarSettingsRequest., must be bigger than or equal to 0.');
        }

        $this->container['booking_window_days'] = $booking_window_days;

        return $this;
    }

    /**
     * Gets allow_requests_beyond_booking_window
     *
     * @return bool|null
     */
    public function getAllowRequestsBeyondBookingWindow(): ?bool
    {
        return $this->container['allow_requests_beyond_booking_window'];
    }

    /**
     * Sets allow_requests_beyond_booking_window
     *
     * @param bool|null $allow_requests_beyond_booking_window allow_requests_beyond_booking_window
     *
     * @return $this
     */
    public function setAllowRequestsBeyondBookingWindow(?bool $allow_requests_beyond_booking_window): static
    {
        if (is_null($allow_requests_beyond_booking_window)) {
            throw new InvalidArgumentException('non-nullable allow_requests_beyond_booking_window cannot be null');
        }
        $this->container['allow_requests_beyond_booking_window'] = $allow_requests_beyond_booking_window;

        return $this;
    }

    /**
     * Gets preparation_nights
     *
     * @return int|null
     */
    public function getPreparationNights(): ?int
    {
        return $this->container['preparation_nights'];
    }

    /**
     * Sets preparation_nights
     *
     * @param int|null $preparation_nights preparation_nights
     *
     * @return $this
     */
    public function setPreparationNights(?int $preparation_nights): static
    {
        if (is_null($preparation_nights)) {
            throw new InvalidArgumentException('non-nullable preparation_nights cannot be null');
        }

        if (($preparation_nights > 2)) {
            throw new InvalidArgumentException('invalid value for $preparation_nights when calling UpdateListingCalendarSettingsRequest., must be smaller than or equal to 2.');
        }
        if (($preparation_nights < 0)) {
            throw new InvalidArgumentException('invalid value for $preparation_nights when calling UpdateListingCalendarSettingsRequest., must be bigger than or equal to 0.');
        }

        $this->container['preparation_nights'] = $preparation_nights;

        return $this;
    }

    /**
     * Gets check_in_days
     *
     * @return int[]|null
     */
    public function getCheckInDays(): ?array
    {
        return $this->container['check_in_days'];
    }

    /**
     * Sets check_in_days
     *
     * @param int[]|null $check_in_days check_in_days
     *
     * @return $this
     */
    public function setCheckInDays(?array $check_in_days): static
    {
        if (is_null($check_in_days)) {
            throw new InvalidArgumentException('non-nullable check_in_days cannot be null');
        }

        if ((count($check_in_days) > 7)) {
            throw new InvalidArgumentException('invalid value for $check_in_days when calling UpdateListingCalendarSettingsRequest., number of items must be less than or equal to 7.');
        }
        if ((count($check_in_days) < 1)) {
            throw new InvalidArgumentException('invalid length for $check_in_days when calling UpdateListingCalendarSettingsRequest., number of items must be greater than or equal to 1.');
        }
        $this->container['check_in_days'] = $check_in_days;

        return $this;
    }

    /**
     * Gets check_out_days
     *
     * @return int[]|null
     */
    public function getCheckOutDays(): ?array
    {
        return $this->container['check_out_days'];
    }

    /**
     * Sets check_out_days
     *
     * @param int[]|null $check_out_days check_out_days
     *
     * @return $this
     */
    public function setCheckOutDays(?array $check_out_days): static
    {
        if (is_null($check_out_days)) {
            throw new InvalidArgumentException('non-nullable check_out_days cannot be null');
        }

        if ((count($check_out_days) > 7)) {
            throw new InvalidArgumentException('invalid value for $check_out_days when calling UpdateListingCalendarSettingsRequest., number of items must be less than or equal to 7.');
        }
        if ((count($check_out_days) < 1)) {
            throw new InvalidArgumentException('invalid length for $check_out_days when calling UpdateListingCalendarSettingsRequest., number of items must be greater than or equal to 1.');
        }
        $this->container['check_out_days'] = $check_out_days;

        return $this;
    }

    /**
     * Gets min_nights_by_weekday
     *
     * @return \Repull\Model\UpdateListingCalendarSettingsRequestMinNightsByWeekdayInner[]|null
     */
    public function getMinNightsByWeekday(): ?array
    {
        return $this->container['min_nights_by_weekday'];
    }

    /**
     * Sets min_nights_by_weekday
     *
     * @param \Repull\Model\UpdateListingCalendarSettingsRequestMinNightsByWeekdayInner[]|null $min_nights_by_weekday One entry per weekday. `[]` clears them.
     *
     * @return $this
     */
    public function setMinNightsByWeekday(?array $min_nights_by_weekday): static
    {
        if (is_null($min_nights_by_weekday)) {
            throw new InvalidArgumentException('non-nullable min_nights_by_weekday cannot be null');
        }

        if ((count($min_nights_by_weekday) > 7)) {
            throw new InvalidArgumentException('invalid value for $min_nights_by_weekday when calling UpdateListingCalendarSettingsRequest., number of items must be less than or equal to 7.');
        }
        $this->container['min_nights_by_weekday'] = $min_nights_by_weekday;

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


