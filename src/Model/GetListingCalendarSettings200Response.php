<?php
/**
 * GetListingCalendarSettings200Response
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
 * GetListingCalendarSettings200Response Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class GetListingCalendarSettings200Response implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'get_listing_calendar_settings_200_response';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'listing_id' => 'string',
        'channel' => 'string',
        'default_min_nights' => 'int',
        'default_max_nights' => 'int',
        'allow_requests_above_max_nights' => 'bool',
        'advance_notice_hours' => 'int',
        'allow_requests_inside_advance_notice' => 'bool',
        'booking_window_days' => 'int',
        'booking_window_unlimited' => 'bool',
        'allow_requests_beyond_booking_window' => 'bool',
        'preparation_nights' => 'int',
        'check_in_days' => 'int[]',
        'check_out_days' => 'int[]',
        'min_nights_by_weekday' => '\Repull\Model\GetListingCalendarSettings200ResponseMinNightsByWeekdayInner[]',
        'updated_at' => '\DateTime',
        'import_notice' => '\Repull\Model\ImportNotice'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'listing_id' => null,
        'channel' => null,
        'default_min_nights' => null,
        'default_max_nights' => null,
        'allow_requests_above_max_nights' => null,
        'advance_notice_hours' => null,
        'allow_requests_inside_advance_notice' => null,
        'booking_window_days' => null,
        'booking_window_unlimited' => null,
        'allow_requests_beyond_booking_window' => null,
        'preparation_nights' => null,
        'check_in_days' => null,
        'check_out_days' => null,
        'min_nights_by_weekday' => null,
        'updated_at' => 'date-time',
        'import_notice' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'listing_id' => false,
        'channel' => false,
        'default_min_nights' => true,
        'default_max_nights' => true,
        'allow_requests_above_max_nights' => true,
        'advance_notice_hours' => true,
        'allow_requests_inside_advance_notice' => true,
        'booking_window_days' => true,
        'booking_window_unlimited' => true,
        'allow_requests_beyond_booking_window' => true,
        'preparation_nights' => true,
        'check_in_days' => true,
        'check_out_days' => true,
        'min_nights_by_weekday' => true,
        'updated_at' => true,
        'import_notice' => false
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
        'listing_id' => 'listingId',
        'channel' => 'channel',
        'default_min_nights' => 'defaultMinNights',
        'default_max_nights' => 'defaultMaxNights',
        'allow_requests_above_max_nights' => 'allowRequestsAboveMaxNights',
        'advance_notice_hours' => 'advanceNoticeHours',
        'allow_requests_inside_advance_notice' => 'allowRequestsInsideAdvanceNotice',
        'booking_window_days' => 'bookingWindowDays',
        'booking_window_unlimited' => 'bookingWindowUnlimited',
        'allow_requests_beyond_booking_window' => 'allowRequestsBeyondBookingWindow',
        'preparation_nights' => 'preparationNights',
        'check_in_days' => 'checkInDays',
        'check_out_days' => 'checkOutDays',
        'min_nights_by_weekday' => 'minNightsByWeekday',
        'updated_at' => 'updatedAt',
        'import_notice' => 'importNotice'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'listing_id' => 'setListingId',
        'channel' => 'setChannel',
        'default_min_nights' => 'setDefaultMinNights',
        'default_max_nights' => 'setDefaultMaxNights',
        'allow_requests_above_max_nights' => 'setAllowRequestsAboveMaxNights',
        'advance_notice_hours' => 'setAdvanceNoticeHours',
        'allow_requests_inside_advance_notice' => 'setAllowRequestsInsideAdvanceNotice',
        'booking_window_days' => 'setBookingWindowDays',
        'booking_window_unlimited' => 'setBookingWindowUnlimited',
        'allow_requests_beyond_booking_window' => 'setAllowRequestsBeyondBookingWindow',
        'preparation_nights' => 'setPreparationNights',
        'check_in_days' => 'setCheckInDays',
        'check_out_days' => 'setCheckOutDays',
        'min_nights_by_weekday' => 'setMinNightsByWeekday',
        'updated_at' => 'setUpdatedAt',
        'import_notice' => 'setImportNotice'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'listing_id' => 'getListingId',
        'channel' => 'getChannel',
        'default_min_nights' => 'getDefaultMinNights',
        'default_max_nights' => 'getDefaultMaxNights',
        'allow_requests_above_max_nights' => 'getAllowRequestsAboveMaxNights',
        'advance_notice_hours' => 'getAdvanceNoticeHours',
        'allow_requests_inside_advance_notice' => 'getAllowRequestsInsideAdvanceNotice',
        'booking_window_days' => 'getBookingWindowDays',
        'booking_window_unlimited' => 'getBookingWindowUnlimited',
        'allow_requests_beyond_booking_window' => 'getAllowRequestsBeyondBookingWindow',
        'preparation_nights' => 'getPreparationNights',
        'check_in_days' => 'getCheckInDays',
        'check_out_days' => 'getCheckOutDays',
        'min_nights_by_weekday' => 'getMinNightsByWeekday',
        'updated_at' => 'getUpdatedAt',
        'import_notice' => 'getImportNotice'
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

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getChannelAllowableValues()
    {
        return [
            self::CHANNEL_AIRBNB,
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
        $this->setIfExists('listing_id', $data ?? [], null);
        $this->setIfExists('channel', $data ?? [], null);
        $this->setIfExists('default_min_nights', $data ?? [], null);
        $this->setIfExists('default_max_nights', $data ?? [], null);
        $this->setIfExists('allow_requests_above_max_nights', $data ?? [], null);
        $this->setIfExists('advance_notice_hours', $data ?? [], null);
        $this->setIfExists('allow_requests_inside_advance_notice', $data ?? [], null);
        $this->setIfExists('booking_window_days', $data ?? [], null);
        $this->setIfExists('booking_window_unlimited', $data ?? [], null);
        $this->setIfExists('allow_requests_beyond_booking_window', $data ?? [], null);
        $this->setIfExists('preparation_nights', $data ?? [], null);
        $this->setIfExists('check_in_days', $data ?? [], null);
        $this->setIfExists('check_out_days', $data ?? [], null);
        $this->setIfExists('min_nights_by_weekday', $data ?? [], null);
        $this->setIfExists('updated_at', $data ?? [], null);
        $this->setIfExists('import_notice', $data ?? [], null);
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

        if (!is_null($this->container['preparation_nights']) && ($this->container['preparation_nights'] > 2)) {
            $invalidProperties[] = "invalid value for 'preparation_nights', must be smaller than or equal to 2.";
        }

        if (!is_null($this->container['preparation_nights']) && ($this->container['preparation_nights'] < 0)) {
            $invalidProperties[] = "invalid value for 'preparation_nights', must be bigger than or equal to 0.";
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
     * @param string|null $channel The channel these settings belong to.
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
     * @param int|null $default_min_nights Shortest stay, in nights, unless a date sets its own.
     *
     * @return $this
     */
    public function setDefaultMinNights(?int $default_min_nights): static
    {
        if (is_null($default_min_nights)) {
            array_push($this->openAPINullablesSetToNull, 'default_min_nights');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('default_min_nights', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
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
     * @param int|null $default_max_nights Longest stay, in nights, unless a date sets its own.
     *
     * @return $this
     */
    public function setDefaultMaxNights(?int $default_max_nights): static
    {
        if (is_null($default_max_nights)) {
            array_push($this->openAPINullablesSetToNull, 'default_max_nights');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('default_max_nights', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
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
     * @param bool|null $allow_requests_above_max_nights Whether guests may still request a stay longer than `defaultMaxNights`.
     *
     * @return $this
     */
    public function setAllowRequestsAboveMaxNights(?bool $allow_requests_above_max_nights): static
    {
        if (is_null($allow_requests_above_max_nights)) {
            array_push($this->openAPINullablesSetToNull, 'allow_requests_above_max_nights');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('allow_requests_above_max_nights', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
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
     * @param int|null $advance_notice_hours Notice a booking needs: 0-24, 48, 72 or 168 hours. Airbnb counts it back from 11:59 PM on the check-in day in the listing's time zone, so 0-23 is a same-day cutoff (`3` = same-day bookings until 9 PM); 24 and above means no same-day bookings.
     *
     * @return $this
     */
    public function setAdvanceNoticeHours(?int $advance_notice_hours): static
    {
        if (is_null($advance_notice_hours)) {
            array_push($this->openAPINullablesSetToNull, 'advance_notice_hours');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('advance_notice_hours', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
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
     * @param bool|null $allow_requests_inside_advance_notice Whether guests may still request to book inside the notice period.
     *
     * @return $this
     */
    public function setAllowRequestsInsideAdvanceNotice(?bool $allow_requests_inside_advance_notice): static
    {
        if (is_null($allow_requests_inside_advance_notice)) {
            array_push($this->openAPINullablesSetToNull, 'allow_requests_inside_advance_notice');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('allow_requests_inside_advance_notice', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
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
     * @param int|null $booking_window_days How far ahead guests may book, in days. `null` when there is no limit (`bookingWindowUnlimited: true`) or none is stored.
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
        $this->container['booking_window_days'] = $booking_window_days;

        return $this;
    }

    /**
     * Gets booking_window_unlimited
     *
     * @return bool|null
     */
    public function getBookingWindowUnlimited(): ?bool
    {
        return $this->container['booking_window_unlimited'];
    }

    /**
     * Sets booking_window_unlimited
     *
     * @param bool|null $booking_window_unlimited booking_window_unlimited
     *
     * @return $this
     */
    public function setBookingWindowUnlimited(?bool $booking_window_unlimited): static
    {
        if (is_null($booking_window_unlimited)) {
            array_push($this->openAPINullablesSetToNull, 'booking_window_unlimited');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('booking_window_unlimited', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['booking_window_unlimited'] = $booking_window_unlimited;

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
     * @param bool|null $allow_requests_beyond_booking_window Whether guests may request dates beyond the booking window.
     *
     * @return $this
     */
    public function setAllowRequestsBeyondBookingWindow(?bool $allow_requests_beyond_booking_window): static
    {
        if (is_null($allow_requests_beyond_booking_window)) {
            array_push($this->openAPINullablesSetToNull, 'allow_requests_beyond_booking_window');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('allow_requests_beyond_booking_window', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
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
     * @param int|null $preparation_nights Nights blocked before and after each stay.
     *
     * @return $this
     */
    public function setPreparationNights(?int $preparation_nights): static
    {
        if (is_null($preparation_nights)) {
            array_push($this->openAPINullablesSetToNull, 'preparation_nights');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('preparation_nights', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }

        if (!is_null($preparation_nights) && ($preparation_nights > 2)) {
            throw new InvalidArgumentException('invalid value for $preparation_nights when calling GetListingCalendarSettings200Response., must be smaller than or equal to 2.');
        }
        if (!is_null($preparation_nights) && ($preparation_nights < 0)) {
            throw new InvalidArgumentException('invalid value for $preparation_nights when calling GetListingCalendarSettings200Response., must be bigger than or equal to 0.');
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
     * @param int[]|null $check_in_days Weekdays a stay may start on. All seven = any day.
     *
     * @return $this
     */
    public function setCheckInDays(?array $check_in_days): static
    {
        if (is_null($check_in_days)) {
            array_push($this->openAPINullablesSetToNull, 'check_in_days');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('check_in_days', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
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
     * @param int[]|null $check_out_days Weekdays a stay may end on. All seven = any day.
     *
     * @return $this
     */
    public function setCheckOutDays(?array $check_out_days): static
    {
        if (is_null($check_out_days)) {
            array_push($this->openAPINullablesSetToNull, 'check_out_days');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('check_out_days', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['check_out_days'] = $check_out_days;

        return $this;
    }

    /**
     * Gets min_nights_by_weekday
     *
     * @return \Repull\Model\GetListingCalendarSettings200ResponseMinNightsByWeekdayInner[]|null
     */
    public function getMinNightsByWeekday(): ?array
    {
        return $this->container['min_nights_by_weekday'];
    }

    /**
     * Sets min_nights_by_weekday
     *
     * @param \Repull\Model\GetListingCalendarSettings200ResponseMinNightsByWeekdayInner[]|null $min_nights_by_weekday Minimum stay for stays starting on a given weekday.
     *
     * @return $this
     */
    public function setMinNightsByWeekday(?array $min_nights_by_weekday): static
    {
        if (is_null($min_nights_by_weekday)) {
            array_push($this->openAPINullablesSetToNull, 'min_nights_by_weekday');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('min_nights_by_weekday', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['min_nights_by_weekday'] = $min_nights_by_weekday;

        return $this;
    }

    /**
     * Gets updated_at
     *
     * @return \DateTime|null
     */
    public function getUpdatedAt(): ?\DateTime
    {
        return $this->container['updated_at'];
    }

    /**
     * Sets updated_at
     *
     * @param \DateTime|null $updated_at When Repull last stored these settings.
     *
     * @return $this
     */
    public function setUpdatedAt(?\DateTime $updated_at): static
    {
        if (is_null($updated_at)) {
            array_push($this->openAPINullablesSetToNull, 'updated_at');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('updated_at', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['updated_at'] = $updated_at;

        return $this;
    }

    /**
     * Gets import_notice
     *
     * @return \Repull\Model\ImportNotice|null
     */
    public function getImportNotice(): ?\Repull\Model\ImportNotice
    {
        return $this->container['import_notice'];
    }

    /**
     * Sets import_notice
     *
     * @param \Repull\Model\ImportNotice|null $import_notice import_notice
     *
     * @return $this
     */
    public function setImportNotice(?\Repull\Model\ImportNotice $import_notice): static
    {
        if (is_null($import_notice)) {
            throw new InvalidArgumentException('non-nullable import_notice cannot be null');
        }
        $this->container['import_notice'] = $import_notice;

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


