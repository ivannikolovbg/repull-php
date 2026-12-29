<?php
/**
 * GetAirbnbBookingSettings200ResponseData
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
 * GetAirbnbBookingSettings200ResponseData Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class GetAirbnbBookingSettings200ResponseData implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'get_airbnb_booking_settings_200_response_data';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'booking_mode' => 'string',
        'instant_book' => '\Repull\Model\GetAirbnbBookingSettings200ResponseDataInstantBook',
        'check_in' => '\Repull\Model\GetAirbnbBookingSettings200ResponseDataCheckIn',
        'check_out' => '\Repull\Model\GetAirbnbBookingSettings200ResponseDataCheckOut',
        'advance_notice' => '\Repull\Model\GetAirbnbBookingSettings200ResponseDataAdvanceNotice',
        'preparation_time' => '\Repull\Model\GetAirbnbBookingSettings200ResponseDataPreparationTime',
        'booking_window' => '\Repull\Model\GetAirbnbBookingSettings200ResponseDataBookingWindow',
        'cancellation' => '\Repull\Model\GetAirbnbBookingSettings200ResponseDataCancellation',
        'guest_controls' => '\Repull\Model\GetAirbnbBookingSettings200ResponseDataGuestControls',
        'airbnb_property_id' => 'string',
        'property_fields' => 'string[]'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'booking_mode' => null,
        'instant_book' => null,
        'check_in' => null,
        'check_out' => null,
        'advance_notice' => null,
        'preparation_time' => null,
        'booking_window' => null,
        'cancellation' => null,
        'guest_controls' => null,
        'airbnb_property_id' => null,
        'property_fields' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'booking_mode' => true,
        'instant_book' => false,
        'check_in' => false,
        'check_out' => false,
        'advance_notice' => false,
        'preparation_time' => false,
        'booking_window' => false,
        'cancellation' => false,
        'guest_controls' => false,
        'airbnb_property_id' => true,
        'property_fields' => false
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
        'booking_mode' => 'bookingMode',
        'instant_book' => 'instantBook',
        'check_in' => 'checkIn',
        'check_out' => 'checkOut',
        'advance_notice' => 'advanceNotice',
        'preparation_time' => 'preparationTime',
        'booking_window' => 'bookingWindow',
        'cancellation' => 'cancellation',
        'guest_controls' => 'guestControls',
        'airbnb_property_id' => 'airbnbPropertyId',
        'property_fields' => 'propertyFields'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'booking_mode' => 'setBookingMode',
        'instant_book' => 'setInstantBook',
        'check_in' => 'setCheckIn',
        'check_out' => 'setCheckOut',
        'advance_notice' => 'setAdvanceNotice',
        'preparation_time' => 'setPreparationTime',
        'booking_window' => 'setBookingWindow',
        'cancellation' => 'setCancellation',
        'guest_controls' => 'setGuestControls',
        'airbnb_property_id' => 'setAirbnbPropertyId',
        'property_fields' => 'setPropertyFields'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'booking_mode' => 'getBookingMode',
        'instant_book' => 'getInstantBook',
        'check_in' => 'getCheckIn',
        'check_out' => 'getCheckOut',
        'advance_notice' => 'getAdvanceNotice',
        'preparation_time' => 'getPreparationTime',
        'booking_window' => 'getBookingWindow',
        'cancellation' => 'getCancellation',
        'guest_controls' => 'getGuestControls',
        'airbnb_property_id' => 'getAirbnbPropertyId',
        'property_fields' => 'getPropertyFields'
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

    public const BOOKING_MODE_INSTANT_BOOK = 'instant_book';
    public const BOOKING_MODE_REQUEST_TO_BOOK = 'request_to_book';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getBookingModeAllowableValues()
    {
        return [
            self::BOOKING_MODE_INSTANT_BOOK,
            self::BOOKING_MODE_REQUEST_TO_BOOK,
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
        $this->setIfExists('booking_mode', $data ?? [], null);
        $this->setIfExists('instant_book', $data ?? [], null);
        $this->setIfExists('check_in', $data ?? [], null);
        $this->setIfExists('check_out', $data ?? [], null);
        $this->setIfExists('advance_notice', $data ?? [], null);
        $this->setIfExists('preparation_time', $data ?? [], null);
        $this->setIfExists('booking_window', $data ?? [], null);
        $this->setIfExists('cancellation', $data ?? [], null);
        $this->setIfExists('guest_controls', $data ?? [], null);
        $this->setIfExists('airbnb_property_id', $data ?? [], null);
        $this->setIfExists('property_fields', $data ?? [], null);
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

        $allowedValues = self::getBookingModeAllowableValues();
        if (!is_null($this->container['booking_mode']) && !in_array($this->container['booking_mode'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'booking_mode', must be one of '%s'",
                $this->container['booking_mode'],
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
     * Gets booking_mode
     *
     * @return string|null
     */
    public function getBookingMode(): ?string
    {
        return $this->container['booking_mode'];
    }

    /**
     * Sets booking_mode
     *
     * @param string|null $booking_mode Derived from `instantBook`. `request_to_book` means every booking needs the host to approve it.
     *
     * @return $this
     */
    public function setBookingMode(?string $booking_mode): static
    {
        if (is_null($booking_mode)) {
            array_push($this->openAPINullablesSetToNull, 'booking_mode');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('booking_mode', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['booking_mode'] = $booking_mode;

        return $this;
    }

    /**
     * Gets instant_book
     *
     * @return \Repull\Model\GetAirbnbBookingSettings200ResponseDataInstantBook|null
     */
    public function getInstantBook(): ?\Repull\Model\GetAirbnbBookingSettings200ResponseDataInstantBook
    {
        return $this->container['instant_book'];
    }

    /**
     * Sets instant_book
     *
     * @param \Repull\Model\GetAirbnbBookingSettings200ResponseDataInstantBook|null $instant_book instant_book
     *
     * @return $this
     */
    public function setInstantBook(?\Repull\Model\GetAirbnbBookingSettings200ResponseDataInstantBook $instant_book): static
    {
        if (is_null($instant_book)) {
            throw new InvalidArgumentException('non-nullable instant_book cannot be null');
        }
        $this->container['instant_book'] = $instant_book;

        return $this;
    }

    /**
     * Gets check_in
     *
     * @return \Repull\Model\GetAirbnbBookingSettings200ResponseDataCheckIn|null
     */
    public function getCheckIn(): ?\Repull\Model\GetAirbnbBookingSettings200ResponseDataCheckIn
    {
        return $this->container['check_in'];
    }

    /**
     * Sets check_in
     *
     * @param \Repull\Model\GetAirbnbBookingSettings200ResponseDataCheckIn|null $check_in check_in
     *
     * @return $this
     */
    public function setCheckIn(?\Repull\Model\GetAirbnbBookingSettings200ResponseDataCheckIn $check_in): static
    {
        if (is_null($check_in)) {
            throw new InvalidArgumentException('non-nullable check_in cannot be null');
        }
        $this->container['check_in'] = $check_in;

        return $this;
    }

    /**
     * Gets check_out
     *
     * @return \Repull\Model\GetAirbnbBookingSettings200ResponseDataCheckOut|null
     */
    public function getCheckOut(): ?\Repull\Model\GetAirbnbBookingSettings200ResponseDataCheckOut
    {
        return $this->container['check_out'];
    }

    /**
     * Sets check_out
     *
     * @param \Repull\Model\GetAirbnbBookingSettings200ResponseDataCheckOut|null $check_out check_out
     *
     * @return $this
     */
    public function setCheckOut(?\Repull\Model\GetAirbnbBookingSettings200ResponseDataCheckOut $check_out): static
    {
        if (is_null($check_out)) {
            throw new InvalidArgumentException('non-nullable check_out cannot be null');
        }
        $this->container['check_out'] = $check_out;

        return $this;
    }

    /**
     * Gets advance_notice
     *
     * @return \Repull\Model\GetAirbnbBookingSettings200ResponseDataAdvanceNotice|null
     */
    public function getAdvanceNotice(): ?\Repull\Model\GetAirbnbBookingSettings200ResponseDataAdvanceNotice
    {
        return $this->container['advance_notice'];
    }

    /**
     * Sets advance_notice
     *
     * @param \Repull\Model\GetAirbnbBookingSettings200ResponseDataAdvanceNotice|null $advance_notice advance_notice
     *
     * @return $this
     */
    public function setAdvanceNotice(?\Repull\Model\GetAirbnbBookingSettings200ResponseDataAdvanceNotice $advance_notice): static
    {
        if (is_null($advance_notice)) {
            throw new InvalidArgumentException('non-nullable advance_notice cannot be null');
        }
        $this->container['advance_notice'] = $advance_notice;

        return $this;
    }

    /**
     * Gets preparation_time
     *
     * @return \Repull\Model\GetAirbnbBookingSettings200ResponseDataPreparationTime|null
     */
    public function getPreparationTime(): ?\Repull\Model\GetAirbnbBookingSettings200ResponseDataPreparationTime
    {
        return $this->container['preparation_time'];
    }

    /**
     * Sets preparation_time
     *
     * @param \Repull\Model\GetAirbnbBookingSettings200ResponseDataPreparationTime|null $preparation_time preparation_time
     *
     * @return $this
     */
    public function setPreparationTime(?\Repull\Model\GetAirbnbBookingSettings200ResponseDataPreparationTime $preparation_time): static
    {
        if (is_null($preparation_time)) {
            throw new InvalidArgumentException('non-nullable preparation_time cannot be null');
        }
        $this->container['preparation_time'] = $preparation_time;

        return $this;
    }

    /**
     * Gets booking_window
     *
     * @return \Repull\Model\GetAirbnbBookingSettings200ResponseDataBookingWindow|null
     */
    public function getBookingWindow(): ?\Repull\Model\GetAirbnbBookingSettings200ResponseDataBookingWindow
    {
        return $this->container['booking_window'];
    }

    /**
     * Sets booking_window
     *
     * @param \Repull\Model\GetAirbnbBookingSettings200ResponseDataBookingWindow|null $booking_window booking_window
     *
     * @return $this
     */
    public function setBookingWindow(?\Repull\Model\GetAirbnbBookingSettings200ResponseDataBookingWindow $booking_window): static
    {
        if (is_null($booking_window)) {
            throw new InvalidArgumentException('non-nullable booking_window cannot be null');
        }
        $this->container['booking_window'] = $booking_window;

        return $this;
    }

    /**
     * Gets cancellation
     *
     * @return \Repull\Model\GetAirbnbBookingSettings200ResponseDataCancellation|null
     */
    public function getCancellation(): ?\Repull\Model\GetAirbnbBookingSettings200ResponseDataCancellation
    {
        return $this->container['cancellation'];
    }

    /**
     * Sets cancellation
     *
     * @param \Repull\Model\GetAirbnbBookingSettings200ResponseDataCancellation|null $cancellation cancellation
     *
     * @return $this
     */
    public function setCancellation(?\Repull\Model\GetAirbnbBookingSettings200ResponseDataCancellation $cancellation): static
    {
        if (is_null($cancellation)) {
            throw new InvalidArgumentException('non-nullable cancellation cannot be null');
        }
        $this->container['cancellation'] = $cancellation;

        return $this;
    }

    /**
     * Gets guest_controls
     *
     * @return \Repull\Model\GetAirbnbBookingSettings200ResponseDataGuestControls|null
     */
    public function getGuestControls(): ?\Repull\Model\GetAirbnbBookingSettings200ResponseDataGuestControls
    {
        return $this->container['guest_controls'];
    }

    /**
     * Sets guest_controls
     *
     * @param \Repull\Model\GetAirbnbBookingSettings200ResponseDataGuestControls|null $guest_controls guest_controls
     *
     * @return $this
     */
    public function setGuestControls(?\Repull\Model\GetAirbnbBookingSettings200ResponseDataGuestControls $guest_controls): static
    {
        if (is_null($guest_controls)) {
            throw new InvalidArgumentException('non-nullable guest_controls cannot be null');
        }
        $this->container['guest_controls'] = $guest_controls;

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
     * @param string|null $airbnb_property_id The Airbnb property this listing is grouped into (B&B and serviced-apartment listings sharing a host and an address), else `null`. For a grouped listing the property owns check-in/out, Instant Book and the cancellation policy, and they are the same for every room.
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
     * Gets property_fields
     *
     * @return string[]|null
     */
    public function getPropertyFields(): ?array
    {
        return $this->container['property_fields'];
    }

    /**
     * Sets property_fields
     *
     * @param string[]|null $property_fields The fields read live from the Airbnb property (grouped listings only), e.g. `checkIn`, `instantBook`, `cancellation.shortStayPolicy`. Empty when the listing is not grouped, or when the property could not be read and the stored copy is shown.
     *
     * @return $this
     */
    public function setPropertyFields(?array $property_fields): static
    {
        if (is_null($property_fields)) {
            throw new InvalidArgumentException('non-nullable property_fields cannot be null');
        }
        $this->container['property_fields'] = $property_fields;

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


