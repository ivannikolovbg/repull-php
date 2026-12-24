<?php
/**
 * AirbnbCalendarOperation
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
 * AirbnbCalendarOperation Class Doc Comment
 *
 * @description One calendar operation, applied to every date it names. Supply either &#x60;dates&#x60; OR a &#x60;start_date&#x60; + &#x60;end_date&#x60; pair (not both). Unknown fields are refused with &#x60;422 invalid_params&#x60; rather than dropped, so a misspelling such as &#x60;price&#x60; (the field is &#x60;daily_price&#x60;) can never look like a successful write.
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class AirbnbCalendarOperation implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'AirbnbCalendarOperation';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'start_date' => '\DateTime',
        'end_date' => '\DateTime',
        'dates' => 'string[]',
        'daily_price' => 'float',
        'availability' => 'string',
        'busy_subtype' => 'string',
        'min_nights' => 'int',
        'max_nights' => 'int',
        'closed_to_arrival' => 'bool',
        'closed_to_departure' => 'bool',
        'notes' => 'string',
        'available_count' => 'int'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'start_date' => 'date',
        'end_date' => 'date',
        'dates' => null,
        'daily_price' => null,
        'availability' => null,
        'busy_subtype' => null,
        'min_nights' => null,
        'max_nights' => null,
        'closed_to_arrival' => null,
        'closed_to_departure' => null,
        'notes' => null,
        'available_count' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'start_date' => true,
        'end_date' => true,
        'dates' => true,
        'daily_price' => true,
        'availability' => true,
        'busy_subtype' => true,
        'min_nights' => true,
        'max_nights' => true,
        'closed_to_arrival' => true,
        'closed_to_departure' => true,
        'notes' => true,
        'available_count' => true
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
        'start_date' => 'start_date',
        'end_date' => 'end_date',
        'dates' => 'dates',
        'daily_price' => 'daily_price',
        'availability' => 'availability',
        'busy_subtype' => 'busy_subtype',
        'min_nights' => 'min_nights',
        'max_nights' => 'max_nights',
        'closed_to_arrival' => 'closed_to_arrival',
        'closed_to_departure' => 'closed_to_departure',
        'notes' => 'notes',
        'available_count' => 'available_count'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'start_date' => 'setStartDate',
        'end_date' => 'setEndDate',
        'dates' => 'setDates',
        'daily_price' => 'setDailyPrice',
        'availability' => 'setAvailability',
        'busy_subtype' => 'setBusySubtype',
        'min_nights' => 'setMinNights',
        'max_nights' => 'setMaxNights',
        'closed_to_arrival' => 'setClosedToArrival',
        'closed_to_departure' => 'setClosedToDeparture',
        'notes' => 'setNotes',
        'available_count' => 'setAvailableCount'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'start_date' => 'getStartDate',
        'end_date' => 'getEndDate',
        'dates' => 'getDates',
        'daily_price' => 'getDailyPrice',
        'availability' => 'getAvailability',
        'busy_subtype' => 'getBusySubtype',
        'min_nights' => 'getMinNights',
        'max_nights' => 'getMaxNights',
        'closed_to_arrival' => 'getClosedToArrival',
        'closed_to_departure' => 'getClosedToDeparture',
        'notes' => 'getNotes',
        'available_count' => 'getAvailableCount'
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

    public const AVAILABILITY_AVAILABLE = 'available';
    public const AVAILABILITY_UNAVAILABLE = 'unavailable';
    public const AVAILABILITY__DEFAULT = 'default';
    public const BUSY_SUBTYPE_BLOCKED_BY_HOST = 'BLOCKED_BY_HOST';
    public const BUSY_SUBTYPE_OUTSIDE_RESERVATION = 'OUTSIDE_RESERVATION';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getAvailabilityAllowableValues()
    {
        return [
            self::AVAILABILITY_AVAILABLE,
            self::AVAILABILITY_UNAVAILABLE,
            self::AVAILABILITY__DEFAULT,
        ];
    }

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getBusySubtypeAllowableValues()
    {
        return [
            self::BUSY_SUBTYPE_BLOCKED_BY_HOST,
            self::BUSY_SUBTYPE_OUTSIDE_RESERVATION,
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
        $this->setIfExists('start_date', $data ?? [], null);
        $this->setIfExists('end_date', $data ?? [], null);
        $this->setIfExists('dates', $data ?? [], null);
        $this->setIfExists('daily_price', $data ?? [], null);
        $this->setIfExists('availability', $data ?? [], null);
        $this->setIfExists('busy_subtype', $data ?? [], null);
        $this->setIfExists('min_nights', $data ?? [], null);
        $this->setIfExists('max_nights', $data ?? [], null);
        $this->setIfExists('closed_to_arrival', $data ?? [], null);
        $this->setIfExists('closed_to_departure', $data ?? [], null);
        $this->setIfExists('notes', $data ?? [], null);
        $this->setIfExists('available_count', $data ?? [], null);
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

        if (!is_null($this->container['dates']) && (count($this->container['dates']) < 1)) {
            $invalidProperties[] = "invalid value for 'dates', number of items must be greater than or equal to 1.";
        }

        if (!is_null($this->container['daily_price']) && ($this->container['daily_price'] < 0)) {
            $invalidProperties[] = "invalid value for 'daily_price', must be bigger than or equal to 0.";
        }

        $allowedValues = self::getAvailabilityAllowableValues();
        if (!is_null($this->container['availability']) && !in_array($this->container['availability'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'availability', must be one of '%s'",
                $this->container['availability'],
                implode("', '", $allowedValues)
            );
        }

        $allowedValues = self::getBusySubtypeAllowableValues();
        if (!is_null($this->container['busy_subtype']) && !in_array($this->container['busy_subtype'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'busy_subtype', must be one of '%s'",
                $this->container['busy_subtype'],
                implode("', '", $allowedValues)
            );
        }

        if (!is_null($this->container['min_nights']) && ($this->container['min_nights'] > 1125)) {
            $invalidProperties[] = "invalid value for 'min_nights', must be smaller than or equal to 1125.";
        }

        if (!is_null($this->container['min_nights']) && ($this->container['min_nights'] < -1)) {
            $invalidProperties[] = "invalid value for 'min_nights', must be bigger than or equal to -1.";
        }

        if (!is_null($this->container['max_nights']) && ($this->container['max_nights'] > 1125)) {
            $invalidProperties[] = "invalid value for 'max_nights', must be smaller than or equal to 1125.";
        }

        if (!is_null($this->container['max_nights']) && ($this->container['max_nights'] < -1)) {
            $invalidProperties[] = "invalid value for 'max_nights', must be bigger than or equal to -1.";
        }

        if (!is_null($this->container['available_count']) && ($this->container['available_count'] < 0)) {
            $invalidProperties[] = "invalid value for 'available_count', must be bigger than or equal to 0.";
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
     * Gets start_date
     *
     * @return \DateTime|null
     */
    public function getStartDate(): ?\DateTime
    {
        return $this->container['start_date'];
    }

    /**
     * Sets start_date
     *
     * @param \DateTime|null $start_date Inclusive range start, YYYY-MM-DD. Send together with `end_date`.
     *
     * @return $this
     */
    public function setStartDate(?\DateTime $start_date): static
    {
        if (is_null($start_date)) {
            array_push($this->openAPINullablesSetToNull, 'start_date');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('start_date', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['start_date'] = $start_date;

        return $this;
    }

    /**
     * Gets end_date
     *
     * @return \DateTime|null
     */
    public function getEndDate(): ?\DateTime
    {
        return $this->container['end_date'];
    }

    /**
     * Sets end_date
     *
     * @param \DateTime|null $end_date Inclusive range end, YYYY-MM-DD, on or after `start_date`.
     *
     * @return $this
     */
    public function setEndDate(?\DateTime $end_date): static
    {
        if (is_null($end_date)) {
            array_push($this->openAPINullablesSetToNull, 'end_date');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('end_date', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['end_date'] = $end_date;

        return $this;
    }

    /**
     * Gets dates
     *
     * @return string[]|null
     */
    public function getDates(): ?array
    {
        return $this->container['dates'];
    }

    /**
     * Sets dates
     *
     * @param string[]|null $dates Dates as `YYYY-MM-DD`, or inclusive ranges as `YYYY-MM-DD:YYYY-MM-DD` — an alternative to `start_date`/`end_date`.
     *
     * @return $this
     */
    public function setDates(?array $dates): static
    {
        if (is_null($dates)) {
            array_push($this->openAPINullablesSetToNull, 'dates');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('dates', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }


        if (!is_null($dates) && (count($dates) < 1)) {
            throw new InvalidArgumentException('invalid length for $dates when calling AirbnbCalendarOperation., number of items must be greater than or equal to 1.');
        }
        $this->container['dates'] = $dates;

        return $this;
    }

    /**
     * Gets daily_price
     *
     * @return float|null
     */
    public function getDailyPrice(): ?float
    {
        return $this->container['daily_price'];
    }

    /**
     * Sets daily_price
     *
     * @param float|null $daily_price Nightly price override, in the listing currency.
     *
     * @return $this
     */
    public function setDailyPrice(?float $daily_price): static
    {
        if (is_null($daily_price)) {
            array_push($this->openAPINullablesSetToNull, 'daily_price');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('daily_price', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }

        if (!is_null($daily_price) && ($daily_price < 0)) {
            throw new InvalidArgumentException('invalid value for $daily_price when calling AirbnbCalendarOperation., must be bigger than or equal to 0.');
        }

        $this->container['daily_price'] = $daily_price;

        return $this;
    }

    /**
     * Gets availability
     *
     * @return string|null
     */
    public function getAvailability(): ?string
    {
        return $this->container['availability'];
    }

    /**
     * Sets availability
     *
     * @param string|null $availability Stop-sell is expressed here: `unavailable` blocks the date(s); `available` re-opens; `default` reverts to rule-based availability.
     *
     * @return $this
     */
    public function setAvailability(?string $availability): static
    {
        if (is_null($availability)) {
            array_push($this->openAPINullablesSetToNull, 'availability');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('availability', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['availability'] = $availability;

        return $this;
    }

    /**
     * Gets busy_subtype
     *
     * @return string|null
     */
    public function getBusySubtype(): ?string
    {
        return $this->container['busy_subtype'];
    }

    /**
     * Sets busy_subtype
     *
     * @param string|null $busy_subtype Why a blocked date is blocked. Airbnb requires it whenever `availability` is `unavailable`; when you leave it out, Repull sends **`BLOCKED_BY_HOST`**. Use `OUTSIDE_RESERVATION` for a date held by a booking made on another channel.
     *
     * @return $this
     */
    public function setBusySubtype(?string $busy_subtype): static
    {
        if (is_null($busy_subtype)) {
            array_push($this->openAPINullablesSetToNull, 'busy_subtype');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('busy_subtype', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['busy_subtype'] = $busy_subtype;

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
     * @param int|null $min_nights Minimum length of stay for the date(s), 1–1125. Send `-1` to drop the date's own minimum so it follows the listing default again (`default_min_nights`). `0` and `null` do not clear it.
     *
     * @return $this
     */
    public function setMinNights(?int $min_nights): static
    {
        if (is_null($min_nights)) {
            array_push($this->openAPINullablesSetToNull, 'min_nights');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('min_nights', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }

        if (!is_null($min_nights) && ($min_nights > 1125)) {
            throw new InvalidArgumentException('invalid value for $min_nights when calling AirbnbCalendarOperation., must be smaller than or equal to 1125.');
        }
        if (!is_null($min_nights) && ($min_nights < -1)) {
            throw new InvalidArgumentException('invalid value for $min_nights when calling AirbnbCalendarOperation., must be bigger than or equal to -1.');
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
     * @param int|null $max_nights Maximum length of stay for the date(s), 1–1125 and no lower than `min_nights`. Send `-1` to drop the date's own maximum so it follows the listing default again (`default_max_nights`).
     *
     * @return $this
     */
    public function setMaxNights(?int $max_nights): static
    {
        if (is_null($max_nights)) {
            array_push($this->openAPINullablesSetToNull, 'max_nights');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('max_nights', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }

        if (!is_null($max_nights) && ($max_nights > 1125)) {
            throw new InvalidArgumentException('invalid value for $max_nights when calling AirbnbCalendarOperation., must be smaller than or equal to 1125.');
        }
        if (!is_null($max_nights) && ($max_nights < -1)) {
            throw new InvalidArgumentException('invalid value for $max_nights when calling AirbnbCalendarOperation., must be bigger than or equal to -1.');
        }

        $this->container['max_nights'] = $max_nights;

        return $this;
    }

    /**
     * Gets closed_to_arrival
     *
     * @return bool|null
     */
    public function getClosedToArrival(): ?bool
    {
        return $this->container['closed_to_arrival'];
    }

    /**
     * Sets closed_to_arrival
     *
     * @param bool|null $closed_to_arrival Closed-to-arrival — no check-ins on the affected date(s).
     *
     * @return $this
     */
    public function setClosedToArrival(?bool $closed_to_arrival): static
    {
        if (is_null($closed_to_arrival)) {
            array_push($this->openAPINullablesSetToNull, 'closed_to_arrival');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('closed_to_arrival', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['closed_to_arrival'] = $closed_to_arrival;

        return $this;
    }

    /**
     * Gets closed_to_departure
     *
     * @return bool|null
     */
    public function getClosedToDeparture(): ?bool
    {
        return $this->container['closed_to_departure'];
    }

    /**
     * Sets closed_to_departure
     *
     * @param bool|null $closed_to_departure Closed-to-departure — no check-outs on the affected date(s).
     *
     * @return $this
     */
    public function setClosedToDeparture(?bool $closed_to_departure): static
    {
        if (is_null($closed_to_departure)) {
            array_push($this->openAPINullablesSetToNull, 'closed_to_departure');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('closed_to_departure', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['closed_to_departure'] = $closed_to_departure;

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
     * @param string|null $notes notes
     *
     * @return $this
     */
    public function setNotes(?string $notes): static
    {
        if (is_null($notes)) {
            array_push($this->openAPINullablesSetToNull, 'notes');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('notes', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['notes'] = $notes;

        return $this;
    }

    /**
     * Gets available_count
     *
     * @return int|null
     */
    public function getAvailableCount(): ?int
    {
        return $this->container['available_count'];
    }

    /**
     * Sets available_count
     *
     * @param int|null $available_count Airbnb multi-unit listings only: units left to sell on the date(s) (0 closes them). Airbnb never lowers it on a booking. Refused with `409 invalid_state` on a listing that is not multi-unit in Repull (turn it on with `PATCH /v1/listings/{id}` `unitCount`), `422 invalid_params` above its units, `403 forbidden` while multi-unit writes are not open to the workspace.
     *
     * @return $this
     */
    public function setAvailableCount(?int $available_count): static
    {
        if (is_null($available_count)) {
            array_push($this->openAPINullablesSetToNull, 'available_count');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('available_count', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }

        if (!is_null($available_count) && ($available_count < 0)) {
            throw new InvalidArgumentException('invalid value for $available_count when calling AirbnbCalendarOperation., must be bigger than or equal to 0.');
        }

        $this->container['available_count'] = $available_count;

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


