<?php
/**
 * ReservationWebhookObject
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
 * ReservationWebhookObject Class Doc Comment
 *
 * @description Lightweight reservation snapshot delivered as &#x60;data.object&#x60; on every reservation webhook event. Stable across &#x60;reservation.created&#x60;, &#x60;reservation.updated&#x60;, and &#x60;reservation.cancelled&#x60;. Fetch the full reservation via &#x60;GET /v1/reservations/{id}&#x60; if you need pricing, guest contact info, or audit history — those are deliberately omitted to keep deliveries small.  **Stay terms are the one exception to that rule.** &#x60;cancellationPolicy&#x60;, &#x60;checkInTime&#x60; and &#x60;checkOutTime&#x60; ride on every delivery, because the decisions they drive — is a refund owed, when can housekeeping turn the unit over — are made at the moment the webhook lands, not on a follow-up fetch. They are operational parameters of the booking, not contact or payment data. Guest email, payment method and payment reference stay off the snapshot; see &#x60;GET /v1/reservations/{id}&#x60;.  All three are &#x60;null&#x60; when the source channel did not supply them. They are never defaulted: a fabricated policy is worse than a missing one.
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class ReservationWebhookObject implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'ReservationWebhookObject';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'id' => 'int',
        'uid' => 'string',
        'channel' => 'string',
        'listing_id' => 'int',
        'customer_id' => 'int',
        'checkin_date' => '\DateTime',
        'checkout_date' => '\DateTime',
        'status' => 'string',
        'status_detail' => 'string',
        'cancellation_policy' => 'string',
        'check_in_time' => 'string',
        'check_out_time' => 'string',
        'guest_notes' => 'string',
        'conversation_id' => 'string',
        'external_thread_id' => 'string',
        'inquiry_id' => 'string',
        'rate_plan' => '\Repull\Model\ReservationBookingRatePlan',
        'sales_channel' => '\Repull\Model\ReservationSalesChannel',
        'promotions' => '\Repull\Model\ReservationPromotion[]',
        'extra_beds' => '\Repull\Model\ReservationExtraBeds',
        'special_requests' => 'string[]',
        'payment_collection' => '\Repull\Model\ReservationPaymentCollection',
        'card' => '\Repull\Model\VaultCard',
        'primary_guest' => '\Repull\Model\ReservationWebhookObjectPrimaryGuest'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'id' => null,
        'uid' => null,
        'channel' => null,
        'listing_id' => null,
        'customer_id' => null,
        'checkin_date' => 'date',
        'checkout_date' => 'date',
        'status' => null,
        'status_detail' => null,
        'cancellation_policy' => null,
        'check_in_time' => null,
        'check_out_time' => null,
        'guest_notes' => null,
        'conversation_id' => null,
        'external_thread_id' => null,
        'inquiry_id' => null,
        'rate_plan' => null,
        'sales_channel' => null,
        'promotions' => null,
        'extra_beds' => null,
        'special_requests' => null,
        'payment_collection' => null,
        'card' => null,
        'primary_guest' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'id' => false,
        'uid' => false,
        'channel' => false,
        'listing_id' => false,
        'customer_id' => false,
        'checkin_date' => false,
        'checkout_date' => false,
        'status' => false,
        'status_detail' => false,
        'cancellation_policy' => true,
        'check_in_time' => true,
        'check_out_time' => true,
        'guest_notes' => true,
        'conversation_id' => true,
        'external_thread_id' => true,
        'inquiry_id' => true,
        'rate_plan' => true,
        'sales_channel' => true,
        'promotions' => false,
        'extra_beds' => true,
        'special_requests' => false,
        'payment_collection' => true,
        'card' => true,
        'primary_guest' => false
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
        'uid' => 'uid',
        'channel' => 'channel',
        'listing_id' => 'listingId',
        'customer_id' => 'customerId',
        'checkin_date' => 'checkinDate',
        'checkout_date' => 'checkoutDate',
        'status' => 'status',
        'status_detail' => 'statusDetail',
        'cancellation_policy' => 'cancellationPolicy',
        'check_in_time' => 'checkInTime',
        'check_out_time' => 'checkOutTime',
        'guest_notes' => 'guestNotes',
        'conversation_id' => 'conversationId',
        'external_thread_id' => 'externalThreadId',
        'inquiry_id' => 'inquiryId',
        'rate_plan' => 'ratePlan',
        'sales_channel' => 'salesChannel',
        'promotions' => 'promotions',
        'extra_beds' => 'extraBeds',
        'special_requests' => 'specialRequests',
        'payment_collection' => 'paymentCollection',
        'card' => 'card',
        'primary_guest' => 'primaryGuest'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'id' => 'setId',
        'uid' => 'setUid',
        'channel' => 'setChannel',
        'listing_id' => 'setListingId',
        'customer_id' => 'setCustomerId',
        'checkin_date' => 'setCheckinDate',
        'checkout_date' => 'setCheckoutDate',
        'status' => 'setStatus',
        'status_detail' => 'setStatusDetail',
        'cancellation_policy' => 'setCancellationPolicy',
        'check_in_time' => 'setCheckInTime',
        'check_out_time' => 'setCheckOutTime',
        'guest_notes' => 'setGuestNotes',
        'conversation_id' => 'setConversationId',
        'external_thread_id' => 'setExternalThreadId',
        'inquiry_id' => 'setInquiryId',
        'rate_plan' => 'setRatePlan',
        'sales_channel' => 'setSalesChannel',
        'promotions' => 'setPromotions',
        'extra_beds' => 'setExtraBeds',
        'special_requests' => 'setSpecialRequests',
        'payment_collection' => 'setPaymentCollection',
        'card' => 'setCard',
        'primary_guest' => 'setPrimaryGuest'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'id' => 'getId',
        'uid' => 'getUid',
        'channel' => 'getChannel',
        'listing_id' => 'getListingId',
        'customer_id' => 'getCustomerId',
        'checkin_date' => 'getCheckinDate',
        'checkout_date' => 'getCheckoutDate',
        'status' => 'getStatus',
        'status_detail' => 'getStatusDetail',
        'cancellation_policy' => 'getCancellationPolicy',
        'check_in_time' => 'getCheckInTime',
        'check_out_time' => 'getCheckOutTime',
        'guest_notes' => 'getGuestNotes',
        'conversation_id' => 'getConversationId',
        'external_thread_id' => 'getExternalThreadId',
        'inquiry_id' => 'getInquiryId',
        'rate_plan' => 'getRatePlan',
        'sales_channel' => 'getSalesChannel',
        'promotions' => 'getPromotions',
        'extra_beds' => 'getExtraBeds',
        'special_requests' => 'getSpecialRequests',
        'payment_collection' => 'getPaymentCollection',
        'card' => 'getCard',
        'primary_guest' => 'getPrimaryGuest'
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
        $this->setIfExists('id', $data ?? [], null);
        $this->setIfExists('uid', $data ?? [], null);
        $this->setIfExists('channel', $data ?? [], null);
        $this->setIfExists('listing_id', $data ?? [], null);
        $this->setIfExists('customer_id', $data ?? [], null);
        $this->setIfExists('checkin_date', $data ?? [], null);
        $this->setIfExists('checkout_date', $data ?? [], null);
        $this->setIfExists('status', $data ?? [], null);
        $this->setIfExists('status_detail', $data ?? [], null);
        $this->setIfExists('cancellation_policy', $data ?? [], null);
        $this->setIfExists('check_in_time', $data ?? [], null);
        $this->setIfExists('check_out_time', $data ?? [], null);
        $this->setIfExists('guest_notes', $data ?? [], null);
        $this->setIfExists('conversation_id', $data ?? [], null);
        $this->setIfExists('external_thread_id', $data ?? [], null);
        $this->setIfExists('inquiry_id', $data ?? [], null);
        $this->setIfExists('rate_plan', $data ?? [], null);
        $this->setIfExists('sales_channel', $data ?? [], null);
        $this->setIfExists('promotions', $data ?? [], null);
        $this->setIfExists('extra_beds', $data ?? [], null);
        $this->setIfExists('special_requests', $data ?? [], null);
        $this->setIfExists('payment_collection', $data ?? [], null);
        $this->setIfExists('card', $data ?? [], null);
        $this->setIfExists('primary_guest', $data ?? [], null);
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

        if ($this->container['id'] === null) {
            $invalidProperties[] = "'id' can't be null";
        }
        if ($this->container['uid'] === null) {
            $invalidProperties[] = "'uid' can't be null";
        }
        if ($this->container['channel'] === null) {
            $invalidProperties[] = "'channel' can't be null";
        }
        if ($this->container['listing_id'] === null) {
            $invalidProperties[] = "'listing_id' can't be null";
        }
        if ($this->container['customer_id'] === null) {
            $invalidProperties[] = "'customer_id' can't be null";
        }
        if ($this->container['checkin_date'] === null) {
            $invalidProperties[] = "'checkin_date' can't be null";
        }
        if ($this->container['checkout_date'] === null) {
            $invalidProperties[] = "'checkout_date' can't be null";
        }
        if ($this->container['status'] === null) {
            $invalidProperties[] = "'status' can't be null";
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
     * @return int
     */
    public function getId(): int
    {
        return $this->container['id'];
    }

    /**
     * Sets id
     *
     * @param int $id Repull-internal reservation id. Pass to `GET /v1/reservations/{id}`.
     *
     * @return $this
     */
    public function setId(int $id): static
    {
        if (is_null($id)) {
            throw new InvalidArgumentException('non-nullable id cannot be null');
        }
        $this->container['id'] = $id;

        return $this;
    }

    /**
     * Gets uid
     *
     * @return string
     */
    public function getUid(): string
    {
        return $this->container['uid'];
    }

    /**
     * Sets uid
     *
     * @param string $uid Channel-side confirmation code (Airbnb HM-prefixed, Booking.com numeric, etc.). Stable across the lifetime of the reservation.
     *
     * @return $this
     */
    public function setUid(string $uid): static
    {
        if (is_null($uid)) {
            throw new InvalidArgumentException('non-nullable uid cannot be null');
        }
        $this->container['uid'] = $uid;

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
     * @param string $channel Source channel — `airbnb`, `booking`, `vrbo`, `direct`, `owner`, `mid_stay_clean`, etc.
     *
     * @return $this
     */
    public function setChannel(string $channel): static
    {
        if (is_null($channel)) {
            throw new InvalidArgumentException('non-nullable channel cannot be null');
        }
        $this->container['channel'] = $channel;

        return $this;
    }

    /**
     * Gets listing_id
     *
     * @return int
     */
    public function getListingId(): int
    {
        return $this->container['listing_id'];
    }

    /**
     * Sets listing_id
     *
     * @param int $listing_id Repull listing id this reservation is on.
     *
     * @return $this
     */
    public function setListingId(int $listing_id): static
    {
        if (is_null($listing_id)) {
            throw new InvalidArgumentException('non-nullable listing_id cannot be null');
        }
        $this->container['listing_id'] = $listing_id;

        return $this;
    }

    /**
     * Gets customer_id
     *
     * @return int
     */
    public function getCustomerId(): int
    {
        return $this->container['customer_id'];
    }

    /**
     * Sets customer_id
     *
     * @param int $customer_id Workspace (customer) id this reservation belongs to.
     *
     * @return $this
     */
    public function setCustomerId(int $customer_id): static
    {
        if (is_null($customer_id)) {
            throw new InvalidArgumentException('non-nullable customer_id cannot be null');
        }
        $this->container['customer_id'] = $customer_id;

        return $this;
    }

    /**
     * Gets checkin_date
     *
     * @return \DateTime
     */
    public function getCheckinDate(): \DateTime
    {
        return $this->container['checkin_date'];
    }

    /**
     * Sets checkin_date
     *
     * @param \DateTime $checkin_date Check-in date (local property date, no timezone).
     *
     * @return $this
     */
    public function setCheckinDate(\DateTime $checkin_date): static
    {
        if (is_null($checkin_date)) {
            throw new InvalidArgumentException('non-nullable checkin_date cannot be null');
        }
        $this->container['checkin_date'] = $checkin_date;

        return $this;
    }

    /**
     * Gets checkout_date
     *
     * @return \DateTime
     */
    public function getCheckoutDate(): \DateTime
    {
        return $this->container['checkout_date'];
    }

    /**
     * Sets checkout_date
     *
     * @param \DateTime $checkout_date Check-out date (local property date, no timezone).
     *
     * @return $this
     */
    public function setCheckoutDate(\DateTime $checkout_date): static
    {
        if (is_null($checkout_date)) {
            throw new InvalidArgumentException('non-nullable checkout_date cannot be null');
        }
        $this->container['checkout_date'] = $checkout_date;

        return $this;
    }

    /**
     * Gets status
     *
     * @return string
     */
    public function getStatus(): string
    {
        return $this->container['status'];
    }

    /**
     * Sets status
     *
     * @param string $status Lifecycle status — typically `confirmed`, `cancelled`, `pending`, `inquiry`.
     *
     * @return $this
     */
    public function setStatus(string $status): static
    {
        if (is_null($status)) {
            throw new InvalidArgumentException('non-nullable status cannot be null');
        }
        $this->container['status'] = $status;

        return $this;
    }

    /**
     * Gets status_detail
     *
     * @return string|null
     */
    public function getStatusDetail(): ?string
    {
        return $this->container['status_detail'];
    }

    /**
     * Sets status_detail
     *
     * @param string|null $status_detail On a `cancelled` reservation: how it ended, as `Reservation.statusDetail` — including `no_show` (a reported no-show) and `cancelled_invalid_card` (cancelled because the card was invalid). Absent otherwise.
     *
     * @return $this
     */
    public function setStatusDetail(?string $status_detail): static
    {
        if (is_null($status_detail)) {
            throw new InvalidArgumentException('non-nullable status_detail cannot be null');
        }
        $this->container['status_detail'] = $status_detail;

        return $this;
    }

    /**
     * Gets cancellation_policy
     *
     * @return string|null
     */
    public function getCancellationPolicy(): ?string
    {
        return $this->container['cancellation_policy'];
    }

    /**
     * Sets cancellation_policy
     *
     * @param string|null $cancellation_policy Cancellation policy the booking was made under, **verbatim from the source channel** — not normalised, because the codes do not mean the same thing across channels.  - Airbnb, Vrbo, direct and owner bookings carry a named code: `flexible`, `moderate`, `firm_14`, `strict_14_with_grace_period`, `better_strict_with_grace_period`, `super_strict_30`, `super_strict_60`, `tiered_pricing_non_refundable`, `long_term_flexible`, `flexible_new`. - **Booking.com carries its numeric policy id as a string** (`\"1\"`, `\"74\"`, `\"121\"`). It is not self-describing — resolve it against the property's policy set on Booking.com.  `null` when the channel supplied none (iCal-imported bookings, some legacy direct rows).
     *
     * @return $this
     */
    public function setCancellationPolicy(?string $cancellation_policy): static
    {
        if (is_null($cancellation_policy)) {
            array_push($this->openAPINullablesSetToNull, 'cancellation_policy');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('cancellation_policy', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['cancellation_policy'] = $cancellation_policy;

        return $this;
    }

    /**
     * Gets check_in_time
     *
     * @return string|null
     */
    public function getCheckInTime(): ?string
    {
        return $this->container['check_in_time'];
    }

    /**
     * Sets check_in_time
     *
     * @param string|null $check_in_time Local check-in time, `HH:MM` on a 24-hour clock in the **property's own timezone** — not UTC, and not the subscriber's. Usually inherited from the listing policy, but per-reservation where the channel or an agreed early check-in overrides it. `null` when unknown.
     *
     * @return $this
     */
    public function setCheckInTime(?string $check_in_time): static
    {
        if (is_null($check_in_time)) {
            array_push($this->openAPINullablesSetToNull, 'check_in_time');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('check_in_time', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['check_in_time'] = $check_in_time;

        return $this;
    }

    /**
     * Gets check_out_time
     *
     * @return string|null
     */
    public function getCheckOutTime(): ?string
    {
        return $this->container['check_out_time'];
    }

    /**
     * Sets check_out_time
     *
     * @param string|null $check_out_time Local check-out time, `HH:MM` on a 24-hour clock in the property's own timezone. Pair it with `checkoutDate` to schedule the turnover. `null` when unknown.
     *
     * @return $this
     */
    public function setCheckOutTime(?string $check_out_time): static
    {
        if (is_null($check_out_time)) {
            array_push($this->openAPINullablesSetToNull, 'check_out_time');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('check_out_time', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['check_out_time'] = $check_out_time;

        return $this;
    }

    /**
     * Gets guest_notes
     *
     * @return string|null
     */
    public function getGuestNotes(): ?string
    {
        return $this->container['guest_notes'];
    }

    /**
     * Sets guest_notes
     *
     * @param string|null $guest_notes What the guest wrote with the booking — on Booking.com, the estimated arrival time and special requests, or on a Request to Book the message the guest asked with. Free text. `null` when there were none.
     *
     * @return $this
     */
    public function setGuestNotes(?string $guest_notes): static
    {
        if (is_null($guest_notes)) {
            array_push($this->openAPINullablesSetToNull, 'guest_notes');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('guest_notes', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['guest_notes'] = $guest_notes;

        return $this;
    }

    /**
     * Gets conversation_id
     *
     * @return string|null
     */
    public function getConversationId(): ?string
    {
        return $this->container['conversation_id'];
    }

    /**
     * Sets conversation_id
     *
     * @param string|null $conversation_id The conversation with this guest — pass it to `GET /v1/conversations/{id}` and `/v1/conversations/{id}/messages`. It is the same conversation from inquiry through pre-approval to the confirmed booking, and the same id the message webhooks carry, so a booking links straight to the messages that led to it. `null` when the channel has no conversation for this booking.
     *
     * @return $this
     */
    public function setConversationId(?string $conversation_id): static
    {
        if (is_null($conversation_id)) {
            array_push($this->openAPINullablesSetToNull, 'conversation_id');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('conversation_id', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['conversation_id'] = $conversation_id;

        return $this;
    }

    /**
     * Gets external_thread_id
     *
     * @return string|null
     */
    public function getExternalThreadId(): ?string
    {
        return $this->container['external_thread_id'];
    }

    /**
     * Sets external_thread_id
     *
     * @param string|null $external_thread_id The channel's own id for that conversation (Airbnb thread id, Booking.com conversation id, …). `null` when there is none.
     *
     * @return $this
     */
    public function setExternalThreadId(?string $external_thread_id): static
    {
        if (is_null($external_thread_id)) {
            array_push($this->openAPINullablesSetToNull, 'external_thread_id');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('external_thread_id', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['external_thread_id'] = $external_thread_id;

        return $this;
    }

    /**
     * Gets inquiry_id
     *
     * @return string|null
     */
    public function getInquiryId(): ?string
    {
        return $this->container['inquiry_id'];
    }

    /**
     * Sets inquiry_id
     *
     * @param string|null $inquiry_id The inquiry this booking came from (`GET /v1/inquiries`), when the guest asked before booking. When an inquiry turns into a booking, `inquiry.updated` fires with `status: \"booked\"` and this reservation's id. `null` for bookings with no inquiry.
     *
     * @return $this
     */
    public function setInquiryId(?string $inquiry_id): static
    {
        if (is_null($inquiry_id)) {
            array_push($this->openAPINullablesSetToNull, 'inquiry_id');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('inquiry_id', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['inquiry_id'] = $inquiry_id;

        return $this;
    }

    /**
     * Gets rate_plan
     *
     * @return \Repull\Model\ReservationBookingRatePlan|null
     */
    public function getRatePlan(): ?\Repull\Model\ReservationBookingRatePlan
    {
        return $this->container['rate_plan'];
    }

    /**
     * Sets rate_plan
     *
     * @param \Repull\Model\ReservationBookingRatePlan|null $rate_plan Same as `ratePlan` on `GET /v1/reservations/{id}`.
     *
     * @return $this
     */
    public function setRatePlan(?\Repull\Model\ReservationBookingRatePlan $rate_plan): static
    {
        if (is_null($rate_plan)) {
            array_push($this->openAPINullablesSetToNull, 'rate_plan');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('rate_plan', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['rate_plan'] = $rate_plan;

        return $this;
    }

    /**
     * Gets sales_channel
     *
     * @return \Repull\Model\ReservationSalesChannel|null
     */
    public function getSalesChannel(): ?\Repull\Model\ReservationSalesChannel
    {
        return $this->container['sales_channel'];
    }

    /**
     * Sets sales_channel
     *
     * @param \Repull\Model\ReservationSalesChannel|null $sales_channel Same as `salesChannel` on `GET /v1/reservations/{id}`.
     *
     * @return $this
     */
    public function setSalesChannel(?\Repull\Model\ReservationSalesChannel $sales_channel): static
    {
        if (is_null($sales_channel)) {
            array_push($this->openAPINullablesSetToNull, 'sales_channel');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('sales_channel', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['sales_channel'] = $sales_channel;

        return $this;
    }

    /**
     * Gets promotions
     *
     * @return \Repull\Model\ReservationPromotion[]|null
     */
    public function getPromotions(): ?array
    {
        return $this->container['promotions'];
    }

    /**
     * Sets promotions
     *
     * @param \Repull\Model\ReservationPromotion[]|null $promotions Same as `promotions` on `GET /v1/reservations/{id}`.
     *
     * @return $this
     */
    public function setPromotions(?array $promotions): static
    {
        if (is_null($promotions)) {
            throw new InvalidArgumentException('non-nullable promotions cannot be null');
        }
        $this->container['promotions'] = $promotions;

        return $this;
    }

    /**
     * Gets extra_beds
     *
     * @return \Repull\Model\ReservationExtraBeds|null
     */
    public function getExtraBeds(): ?\Repull\Model\ReservationExtraBeds
    {
        return $this->container['extra_beds'];
    }

    /**
     * Sets extra_beds
     *
     * @param \Repull\Model\ReservationExtraBeds|null $extra_beds Same as `extraBeds` on `GET /v1/reservations/{id}`.
     *
     * @return $this
     */
    public function setExtraBeds(?\Repull\Model\ReservationExtraBeds $extra_beds): static
    {
        if (is_null($extra_beds)) {
            array_push($this->openAPINullablesSetToNull, 'extra_beds');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('extra_beds', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['extra_beds'] = $extra_beds;

        return $this;
    }

    /**
     * Gets special_requests
     *
     * @return string[]|null
     */
    public function getSpecialRequests(): ?array
    {
        return $this->container['special_requests'];
    }

    /**
     * Sets special_requests
     *
     * @param string[]|null $special_requests Same as `specialRequests` on `GET /v1/reservations/{id}`.
     *
     * @return $this
     */
    public function setSpecialRequests(?array $special_requests): static
    {
        if (is_null($special_requests)) {
            throw new InvalidArgumentException('non-nullable special_requests cannot be null');
        }
        $this->container['special_requests'] = $special_requests;

        return $this;
    }

    /**
     * Gets payment_collection
     *
     * @return \Repull\Model\ReservationPaymentCollection|null
     */
    public function getPaymentCollection(): ?\Repull\Model\ReservationPaymentCollection
    {
        return $this->container['payment_collection'];
    }

    /**
     * Sets payment_collection
     *
     * @param \Repull\Model\ReservationPaymentCollection|null $payment_collection Same as `paymentCollection` on `GET /v1/reservations/{id}`.
     *
     * @return $this
     */
    public function setPaymentCollection(?\Repull\Model\ReservationPaymentCollection $payment_collection): static
    {
        if (is_null($payment_collection)) {
            array_push($this->openAPINullablesSetToNull, 'payment_collection');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('payment_collection', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['payment_collection'] = $payment_collection;

        return $this;
    }

    /**
     * Gets card
     *
     * @return \Repull\Model\VaultCard|null
     */
    public function getCard(): ?\Repull\Model\VaultCard
    {
        return $this->container['card'];
    }

    /**
     * Sets card
     *
     * @param \Repull\Model\VaultCard|null $card Same as `card` on `GET /v1/reservations/{id}`: only with the card vault on.
     *
     * @return $this
     */
    public function setCard(?\Repull\Model\VaultCard $card): static
    {
        if (is_null($card)) {
            array_push($this->openAPINullablesSetToNull, 'card');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('card', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['card'] = $card;

        return $this;
    }

    /**
     * Gets primary_guest
     *
     * @return \Repull\Model\ReservationWebhookObjectPrimaryGuest|null
     */
    public function getPrimaryGuest(): ?\Repull\Model\ReservationWebhookObjectPrimaryGuest
    {
        return $this->container['primary_guest'];
    }

    /**
     * Sets primary_guest
     *
     * @param \Repull\Model\ReservationWebhookObjectPrimaryGuest|null $primary_guest primary_guest
     *
     * @return $this
     */
    public function setPrimaryGuest(?\Repull\Model\ReservationWebhookObjectPrimaryGuest $primary_guest): static
    {
        if (is_null($primary_guest)) {
            throw new InvalidArgumentException('non-nullable primary_guest cannot be null');
        }
        $this->container['primary_guest'] = $primary_guest;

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


