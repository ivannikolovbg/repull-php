<?php
/**
 * GetAvailability200Response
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
 * GetAvailability200Response Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class GetAvailability200Response implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'get_availability_200_response';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'property_id' => 'string',
        'currency' => 'string',
        'days' => '\Repull\Model\VrboChannelAvailabilityDaysInner[]',
        'coverage' => '\Repull\Model\PropertyAvailabilityCoverage',
        'stored_window' => '\Repull\Model\PropertyAvailabilityStoredWindow',
        'data_freshness' => '\Repull\Model\AirbnbDataFreshness',
        'source' => 'string',
        'channel' => 'string',
        'hotel_id' => 'string',
        'room_id' => 'string',
        'channel_data' => 'array<string,mixed>',
        'vrbo_listing_number' => 'string',
        'warning' => 'string'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'property_id' => null,
        'currency' => null,
        'days' => null,
        'coverage' => null,
        'stored_window' => null,
        'data_freshness' => null,
        'source' => null,
        'channel' => null,
        'hotel_id' => null,
        'room_id' => null,
        'channel_data' => null,
        'vrbo_listing_number' => null,
        'warning' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'property_id' => false,
        'currency' => true,
        'days' => false,
        'coverage' => false,
        'stored_window' => false,
        'data_freshness' => true,
        'source' => false,
        'channel' => false,
        'hotel_id' => false,
        'room_id' => false,
        'channel_data' => false,
        'vrbo_listing_number' => false,
        'warning' => false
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
        'property_id' => 'propertyId',
        'currency' => 'currency',
        'days' => 'days',
        'coverage' => 'coverage',
        'stored_window' => 'storedWindow',
        'data_freshness' => 'dataFreshness',
        'source' => 'source',
        'channel' => 'channel',
        'hotel_id' => 'hotelId',
        'room_id' => 'roomId',
        'channel_data' => 'channelData',
        'vrbo_listing_number' => 'vrboListingNumber',
        'warning' => 'warning'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'property_id' => 'setPropertyId',
        'currency' => 'setCurrency',
        'days' => 'setDays',
        'coverage' => 'setCoverage',
        'stored_window' => 'setStoredWindow',
        'data_freshness' => 'setDataFreshness',
        'source' => 'setSource',
        'channel' => 'setChannel',
        'hotel_id' => 'setHotelId',
        'room_id' => 'setRoomId',
        'channel_data' => 'setChannelData',
        'vrbo_listing_number' => 'setVrboListingNumber',
        'warning' => 'setWarning'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'property_id' => 'getPropertyId',
        'currency' => 'getCurrency',
        'days' => 'getDays',
        'coverage' => 'getCoverage',
        'stored_window' => 'getStoredWindow',
        'data_freshness' => 'getDataFreshness',
        'source' => 'getSource',
        'channel' => 'getChannel',
        'hotel_id' => 'getHotelId',
        'room_id' => 'getRoomId',
        'channel_data' => 'getChannelData',
        'vrbo_listing_number' => 'getVrboListingNumber',
        'warning' => 'getWarning'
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

    public const SOURCE_CHANNEL = 'channel';
    public const CHANNEL_VRBO = 'vrbo';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getSourceAllowableValues()
    {
        return [
            self::SOURCE_CHANNEL,
        ];
    }

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getChannelAllowableValues()
    {
        return [
            self::CHANNEL_VRBO,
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
        $this->setIfExists('property_id', $data ?? [], null);
        $this->setIfExists('currency', $data ?? [], null);
        $this->setIfExists('days', $data ?? [], null);
        $this->setIfExists('coverage', $data ?? [], null);
        $this->setIfExists('stored_window', $data ?? [], null);
        $this->setIfExists('data_freshness', $data ?? [], null);
        $this->setIfExists('source', $data ?? [], null);
        $this->setIfExists('channel', $data ?? [], null);
        $this->setIfExists('hotel_id', $data ?? [], null);
        $this->setIfExists('room_id', $data ?? [], null);
        $this->setIfExists('channel_data', $data ?? [], null);
        $this->setIfExists('vrbo_listing_number', $data ?? [], null);
        $this->setIfExists('warning', $data ?? [], null);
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

        if ($this->container['property_id'] === null) {
            $invalidProperties[] = "'property_id' can't be null";
        }
        if ($this->container['currency'] === null && !$this->isNullableSetToNull('currency')) {
            $invalidProperties[] = "'currency' is required";
        }
        if ($this->container['days'] === null) {
            $invalidProperties[] = "'days' can't be null";
        }
        if ($this->container['coverage'] === null) {
            $invalidProperties[] = "'coverage' can't be null";
        }
        if ($this->container['source'] === null) {
            $invalidProperties[] = "'source' can't be null";
        }
        $allowedValues = self::getSourceAllowableValues();
        if (!is_null($this->container['source']) && !in_array($this->container['source'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'source', must be one of '%s'",
                $this->container['source'],
                implode("', '", $allowedValues)
            );
        }

        if ($this->container['channel'] === null) {
            $invalidProperties[] = "'channel' can't be null";
        }
        $allowedValues = self::getChannelAllowableValues();
        if (!is_null($this->container['channel']) && !in_array($this->container['channel'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'channel', must be one of '%s'",
                $this->container['channel'],
                implode("', '", $allowedValues)
            );
        }

        if ($this->container['hotel_id'] === null) {
            $invalidProperties[] = "'hotel_id' can't be null";
        }
        if ($this->container['room_id'] === null) {
            $invalidProperties[] = "'room_id' can't be null";
        }
        if ($this->container['vrbo_listing_number'] === null) {
            $invalidProperties[] = "'vrbo_listing_number' can't be null";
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
     * @param string $property_id property_id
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
     * Gets currency
     *
     * @return string|null
     */
    public function getCurrency(): ?string
    {
        return $this->container['currency'];
    }

    /**
     * Sets currency
     *
     * @param string|null $currency currency
     *
     * @return $this
     */
    public function setCurrency(?string $currency): static
    {
        if (is_null($currency)) {
            array_push($this->openAPINullablesSetToNull, 'currency');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('currency', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['currency'] = $currency;

        return $this;
    }

    /**
     * Gets days
     *
     * @return \Repull\Model\VrboChannelAvailabilityDaysInner[]
     */
    public function getDays(): array
    {
        return $this->container['days'];
    }

    /**
     * Sets days
     *
     * @param \Repull\Model\VrboChannelAvailabilityDaysInner[] $days days
     *
     * @return $this
     */
    public function setDays(array $days): static
    {
        if (is_null($days)) {
            throw new InvalidArgumentException('non-nullable days cannot be null');
        }
        $this->container['days'] = $days;

        return $this;
    }

    /**
     * Gets coverage
     *
     * @return \Repull\Model\PropertyAvailabilityCoverage
     */
    public function getCoverage(): \Repull\Model\PropertyAvailabilityCoverage
    {
        return $this->container['coverage'];
    }

    /**
     * Sets coverage
     *
     * @param \Repull\Model\PropertyAvailabilityCoverage $coverage coverage
     *
     * @return $this
     */
    public function setCoverage(\Repull\Model\PropertyAvailabilityCoverage $coverage): static
    {
        if (is_null($coverage)) {
            throw new InvalidArgumentException('non-nullable coverage cannot be null');
        }
        $this->container['coverage'] = $coverage;

        return $this;
    }

    /**
     * Gets stored_window
     *
     * @return \Repull\Model\PropertyAvailabilityStoredWindow|null
     */
    public function getStoredWindow(): ?\Repull\Model\PropertyAvailabilityStoredWindow
    {
        return $this->container['stored_window'];
    }

    /**
     * Sets stored_window
     *
     * @param \Repull\Model\PropertyAvailabilityStoredWindow|null $stored_window stored_window
     *
     * @return $this
     */
    public function setStoredWindow(?\Repull\Model\PropertyAvailabilityStoredWindow $stored_window): static
    {
        if (is_null($stored_window)) {
            throw new InvalidArgumentException('non-nullable stored_window cannot be null');
        }
        $this->container['stored_window'] = $stored_window;

        return $this;
    }

    /**
     * Gets data_freshness
     *
     * @return \Repull\Model\AirbnbDataFreshness|null
     */
    public function getDataFreshness(): ?\Repull\Model\AirbnbDataFreshness
    {
        return $this->container['data_freshness'];
    }

    /**
     * Sets data_freshness
     *
     * @param \Repull\Model\AirbnbDataFreshness|null $data_freshness How recently the Airbnb calendar was synced into Repull's copy, as on every Airbnb read. `null` when the property is not on Airbnb. When this listing's calendar was never imported from Airbnb (for example, it was connected while unlisted on Airbnb), it reads `stale: true`, `reason: 'never_synced'` and `lastSyncedAt: null` whatever the account's own last sync — Repull holds only the nights written since. Activating the listing, or `POST /v1/connections/{id}/imports` with `scope: \"listings\"`, imports the missing nights.
     *
     * @return $this
     */
    public function setDataFreshness(?\Repull\Model\AirbnbDataFreshness $data_freshness): static
    {
        if (is_null($data_freshness)) {
            array_push($this->openAPINullablesSetToNull, 'data_freshness');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('data_freshness', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['data_freshness'] = $data_freshness;

        return $this;
    }

    /**
     * Gets source
     *
     * @return string
     */
    public function getSource(): string
    {
        return $this->container['source'];
    }

    /**
     * Sets source
     *
     * @param string $source source
     *
     * @return $this
     */
    public function setSource(string $source): static
    {
        if (is_null($source)) {
            throw new InvalidArgumentException('non-nullable source cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['source'] = $source;

        return $this;
    }

    /**
     * Gets channel
     *
     * @return string
     */
    public function getChannel(): string
    {
        return $this->container['channel'];
    }

    /**
     * Sets channel
     *
     * @param string $channel channel
     *
     * @return $this
     */
    public function setChannel(string $channel): static
    {
        if (is_null($channel)) {
            throw new InvalidArgumentException('non-nullable channel cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['channel'] = $channel;

        return $this;
    }

    /**
     * Gets hotel_id
     *
     * @return string
     */
    public function getHotelId(): string
    {
        return $this->container['hotel_id'];
    }

    /**
     * Sets hotel_id
     *
     * @param string $hotel_id The Booking.com property id.
     *
     * @return $this
     */
    public function setHotelId(string $hotel_id): static
    {
        if (is_null($hotel_id)) {
            throw new InvalidArgumentException('non-nullable hotel_id cannot be null');
        }
        $this->container['hotel_id'] = $hotel_id;

        return $this;
    }

    /**
     * Gets room_id
     *
     * @return string
     */
    public function getRoomId(): string
    {
        return $this->container['room_id'];
    }

    /**
     * Sets room_id
     *
     * @param string $room_id The Booking.com room id this listing is mapped to.
     *
     * @return $this
     */
    public function setRoomId(string $room_id): static
    {
        if (is_null($room_id)) {
            throw new InvalidArgumentException('non-nullable room_id cannot be null');
        }
        $this->container['room_id'] = $room_id;

        return $this;
    }

    /**
     * Gets channel_data
     *
     * @return array<string,mixed>|null
     */
    public function getChannelData(): ?array
    {
        return $this->container['channel_data'];
    }

    /**
     * Sets channel_data
     *
     * @param array<string,mixed>|null $channel_data Only with `include=channel_data`: Vrbo's answer (`vrbo`).
     *
     * @return $this
     */
    public function setChannelData(?array $channel_data): static
    {
        if (is_null($channel_data)) {
            throw new InvalidArgumentException('non-nullable channel_data cannot be null');
        }
        $this->container['channel_data'] = $channel_data;

        return $this;
    }

    /**
     * Gets vrbo_listing_number
     *
     * @return string
     */
    public function getVrboListingNumber(): string
    {
        return $this->container['vrbo_listing_number'];
    }

    /**
     * Sets vrbo_listing_number
     *
     * @param string $vrbo_listing_number vrbo_listing_number
     *
     * @return $this
     */
    public function setVrboListingNumber(string $vrbo_listing_number): static
    {
        if (is_null($vrbo_listing_number)) {
            throw new InvalidArgumentException('non-nullable vrbo_listing_number cannot be null');
        }
        $this->container['vrbo_listing_number'] = $vrbo_listing_number;

        return $this;
    }

    /**
     * Gets warning
     *
     * @return string|null
     */
    public function getWarning(): ?string
    {
        return $this->container['warning'];
    }

    /**
     * Sets warning
     *
     * @param string|null $warning warning
     *
     * @return $this
     */
    public function setWarning(?string $warning): static
    {
        if (is_null($warning)) {
            throw new InvalidArgumentException('non-nullable warning cannot be null');
        }
        $this->container['warning'] = $warning;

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


