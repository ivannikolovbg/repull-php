<?php
/**
 * GetReservation200Response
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
 * GetReservation200Response Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class GetReservation200Response implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'get_reservation_200_response';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'account' => '\Repull\Model\RecordAccount',
        'channel_data' => 'mixed',
        'channel_data_error' => '\Repull\Model\ReservationChannelDataError',
        'id' => 'string',
        'listing_id' => 'string',
        'listing_name' => 'string',
        'guest_id' => 'string',
        'check_in' => '\DateTime',
        'check_out' => '\DateTime',
        'check_in_time' => 'string',
        'check_out_time' => 'string',
        'guest_notes' => 'string',
        'conversation_id' => 'string',
        'external_thread_id' => 'string',
        'inquiry_id' => 'string',
        'status' => 'string',
        'status_detail' => 'string',
        'pending_reason' => 'string',
        'respond_by' => '\DateTime',
        'source' => 'string',
        'platform' => 'string',
        'confirmation_code' => 'string',
        'unit' => '\Repull\Model\ReservationUnit',
        'pms_reservation_id' => 'string',
        'access_codes' => '\Repull\Model\ReservationAccessCode[]',
        'suggested_door_code' => 'string',
        'channel_details' => '\Repull\Model\ReservationChannelDetails',
        'primary_guest' => '\Repull\Model\ReservationPrimaryGuest',
        'occupancy' => '\Repull\Model\ReservationOccupancy',
        'financials' => '\Repull\Model\ReservationFinancials',
        'total_price' => 'string',
        'currency' => 'string',
        'guest_details' => 'array<string,mixed>',
        'created_at' => '\DateTime',
        'updated_at' => '\DateTime',
        'booked_at' => '\DateTime',
        'guest_name' => 'string',
        'rate_plan' => '\Repull\Model\ReservationBookingRatePlan',
        'sales_channel' => '\Repull\Model\ReservationSalesChannel',
        'promotions' => '\Repull\Model\ReservationPromotion[]',
        'extra_beds' => '\Repull\Model\ReservationExtraBeds',
        'special_requests' => 'string[]',
        'payment_collection' => '\Repull\Model\ReservationPaymentCollection',
        'card' => '\Repull\Model\VaultCard',
        'capabilities' => '\Repull\Model\ReservationActionCapabilities',
        'import_notice' => '\Repull\Model\ImportNotice'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'account' => null,
        'channel_data' => null,
        'channel_data_error' => null,
        'id' => null,
        'listing_id' => null,
        'listing_name' => null,
        'guest_id' => null,
        'check_in' => 'date',
        'check_out' => 'date',
        'check_in_time' => null,
        'check_out_time' => null,
        'guest_notes' => null,
        'conversation_id' => null,
        'external_thread_id' => null,
        'inquiry_id' => null,
        'status' => null,
        'status_detail' => null,
        'pending_reason' => null,
        'respond_by' => 'date-time',
        'source' => null,
        'platform' => null,
        'confirmation_code' => null,
        'unit' => null,
        'pms_reservation_id' => null,
        'access_codes' => null,
        'suggested_door_code' => null,
        'channel_details' => null,
        'primary_guest' => null,
        'occupancy' => null,
        'financials' => null,
        'total_price' => null,
        'currency' => null,
        'guest_details' => null,
        'created_at' => 'date-time',
        'updated_at' => 'date-time',
        'booked_at' => 'date-time',
        'guest_name' => null,
        'rate_plan' => null,
        'sales_channel' => null,
        'promotions' => null,
        'extra_beds' => null,
        'special_requests' => null,
        'payment_collection' => null,
        'card' => null,
        'capabilities' => null,
        'import_notice' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'account' => true,
        'channel_data' => true,
        'channel_data_error' => false,
        'id' => false,
        'listing_id' => false,
        'listing_name' => true,
        'guest_id' => false,
        'check_in' => false,
        'check_out' => false,
        'check_in_time' => true,
        'check_out_time' => true,
        'guest_notes' => true,
        'conversation_id' => true,
        'external_thread_id' => true,
        'inquiry_id' => true,
        'status' => false,
        'status_detail' => false,
        'pending_reason' => false,
        'respond_by' => false,
        'source' => true,
        'platform' => true,
        'confirmation_code' => false,
        'unit' => true,
        'pms_reservation_id' => true,
        'access_codes' => true,
        'suggested_door_code' => false,
        'channel_details' => false,
        'primary_guest' => false,
        'occupancy' => false,
        'financials' => false,
        'total_price' => false,
        'currency' => false,
        'guest_details' => false,
        'created_at' => false,
        'updated_at' => false,
        'booked_at' => true,
        'guest_name' => true,
        'rate_plan' => true,
        'sales_channel' => true,
        'promotions' => false,
        'extra_beds' => true,
        'special_requests' => false,
        'payment_collection' => true,
        'card' => true,
        'capabilities' => false,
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
        'account' => 'account',
        'channel_data' => 'channelData',
        'channel_data_error' => 'channelDataError',
        'id' => 'id',
        'listing_id' => 'listingId',
        'listing_name' => 'listingName',
        'guest_id' => 'guestId',
        'check_in' => 'checkIn',
        'check_out' => 'checkOut',
        'check_in_time' => 'checkInTime',
        'check_out_time' => 'checkOutTime',
        'guest_notes' => 'guestNotes',
        'conversation_id' => 'conversationId',
        'external_thread_id' => 'externalThreadId',
        'inquiry_id' => 'inquiryId',
        'status' => 'status',
        'status_detail' => 'statusDetail',
        'pending_reason' => 'pendingReason',
        'respond_by' => 'respondBy',
        'source' => 'source',
        'platform' => 'platform',
        'confirmation_code' => 'confirmationCode',
        'unit' => 'unit',
        'pms_reservation_id' => 'pmsReservationId',
        'access_codes' => 'accessCodes',
        'suggested_door_code' => 'suggestedDoorCode',
        'channel_details' => 'channelDetails',
        'primary_guest' => 'primaryGuest',
        'occupancy' => 'occupancy',
        'financials' => 'financials',
        'total_price' => 'totalPrice',
        'currency' => 'currency',
        'guest_details' => 'guestDetails',
        'created_at' => 'createdAt',
        'updated_at' => 'updatedAt',
        'booked_at' => 'bookedAt',
        'guest_name' => 'guestName',
        'rate_plan' => 'ratePlan',
        'sales_channel' => 'salesChannel',
        'promotions' => 'promotions',
        'extra_beds' => 'extraBeds',
        'special_requests' => 'specialRequests',
        'payment_collection' => 'paymentCollection',
        'card' => 'card',
        'capabilities' => 'capabilities',
        'import_notice' => 'importNotice'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'account' => 'setAccount',
        'channel_data' => 'setChannelData',
        'channel_data_error' => 'setChannelDataError',
        'id' => 'setId',
        'listing_id' => 'setListingId',
        'listing_name' => 'setListingName',
        'guest_id' => 'setGuestId',
        'check_in' => 'setCheckIn',
        'check_out' => 'setCheckOut',
        'check_in_time' => 'setCheckInTime',
        'check_out_time' => 'setCheckOutTime',
        'guest_notes' => 'setGuestNotes',
        'conversation_id' => 'setConversationId',
        'external_thread_id' => 'setExternalThreadId',
        'inquiry_id' => 'setInquiryId',
        'status' => 'setStatus',
        'status_detail' => 'setStatusDetail',
        'pending_reason' => 'setPendingReason',
        'respond_by' => 'setRespondBy',
        'source' => 'setSource',
        'platform' => 'setPlatform',
        'confirmation_code' => 'setConfirmationCode',
        'unit' => 'setUnit',
        'pms_reservation_id' => 'setPmsReservationId',
        'access_codes' => 'setAccessCodes',
        'suggested_door_code' => 'setSuggestedDoorCode',
        'channel_details' => 'setChannelDetails',
        'primary_guest' => 'setPrimaryGuest',
        'occupancy' => 'setOccupancy',
        'financials' => 'setFinancials',
        'total_price' => 'setTotalPrice',
        'currency' => 'setCurrency',
        'guest_details' => 'setGuestDetails',
        'created_at' => 'setCreatedAt',
        'updated_at' => 'setUpdatedAt',
        'booked_at' => 'setBookedAt',
        'guest_name' => 'setGuestName',
        'rate_plan' => 'setRatePlan',
        'sales_channel' => 'setSalesChannel',
        'promotions' => 'setPromotions',
        'extra_beds' => 'setExtraBeds',
        'special_requests' => 'setSpecialRequests',
        'payment_collection' => 'setPaymentCollection',
        'card' => 'setCard',
        'capabilities' => 'setCapabilities',
        'import_notice' => 'setImportNotice'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'account' => 'getAccount',
        'channel_data' => 'getChannelData',
        'channel_data_error' => 'getChannelDataError',
        'id' => 'getId',
        'listing_id' => 'getListingId',
        'listing_name' => 'getListingName',
        'guest_id' => 'getGuestId',
        'check_in' => 'getCheckIn',
        'check_out' => 'getCheckOut',
        'check_in_time' => 'getCheckInTime',
        'check_out_time' => 'getCheckOutTime',
        'guest_notes' => 'getGuestNotes',
        'conversation_id' => 'getConversationId',
        'external_thread_id' => 'getExternalThreadId',
        'inquiry_id' => 'getInquiryId',
        'status' => 'getStatus',
        'status_detail' => 'getStatusDetail',
        'pending_reason' => 'getPendingReason',
        'respond_by' => 'getRespondBy',
        'source' => 'getSource',
        'platform' => 'getPlatform',
        'confirmation_code' => 'getConfirmationCode',
        'unit' => 'getUnit',
        'pms_reservation_id' => 'getPmsReservationId',
        'access_codes' => 'getAccessCodes',
        'suggested_door_code' => 'getSuggestedDoorCode',
        'channel_details' => 'getChannelDetails',
        'primary_guest' => 'getPrimaryGuest',
        'occupancy' => 'getOccupancy',
        'financials' => 'getFinancials',
        'total_price' => 'getTotalPrice',
        'currency' => 'getCurrency',
        'guest_details' => 'getGuestDetails',
        'created_at' => 'getCreatedAt',
        'updated_at' => 'getUpdatedAt',
        'booked_at' => 'getBookedAt',
        'guest_name' => 'getGuestName',
        'rate_plan' => 'getRatePlan',
        'sales_channel' => 'getSalesChannel',
        'promotions' => 'getPromotions',
        'extra_beds' => 'getExtraBeds',
        'special_requests' => 'getSpecialRequests',
        'payment_collection' => 'getPaymentCollection',
        'card' => 'getCard',
        'capabilities' => 'getCapabilities',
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

    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_PENDING = 'pending';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_DETAIL_REQUEST_EXPIRED = 'request_expired';
    public const STATUS_DETAIL_DECLINED = 'declined';
    public const STATUS_DETAIL_REQUEST_VOIDED = 'request_voided';
    public const STATUS_DETAIL_VERIFICATION_FAILED = 'verification_failed';
    public const STATUS_DETAIL_HOLD_VOIDED = 'hold_voided';
    public const STATUS_DETAIL_CANCELLED_BY_GUEST = 'cancelled_by_guest';
    public const STATUS_DETAIL_CANCELLED_BY_HOST = 'cancelled_by_host';
    public const STATUS_DETAIL_CANCELLED_BY_PLATFORM = 'cancelled_by_platform';
    public const STATUS_DETAIL_NO_SHOW = 'no_show';
    public const STATUS_DETAIL_CANCELLED_INVALID_CARD = 'cancelled_invalid_card';
    public const PENDING_REASON_HOST_APPROVAL = 'host_approval';
    public const PENDING_REASON_GUEST_PAYMENT = 'guest_payment';
    public const PENDING_REASON_GUEST_VERIFICATION = 'guest_verification';
    public const SOURCE_AIRBNB = 'airbnb';
    public const SOURCE_BOOKING = 'booking';
    public const SOURCE_VRBO = 'vrbo';
    public const SOURCE_TIKET = 'tiket';
    public const SOURCE_DIRECT = 'direct';
    public const SOURCE_WEBSITE = 'website';
    public const SOURCE_OWNER = 'owner';
    public const SOURCE_OTHER = 'other';
    public const PLATFORM_AIRBNB = 'airbnb';
    public const PLATFORM_BOOKING = 'booking';
    public const PLATFORM_VRBO = 'vrbo';
    public const PLATFORM_TIKET = 'tiket';
    public const PLATFORM_DIRECT = 'direct';
    public const PLATFORM_WEBSITE = 'website';
    public const PLATFORM_OWNER = 'owner';
    public const PLATFORM_OTHER = 'other';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getStatusAllowableValues()
    {
        return [
            self::STATUS_CONFIRMED,
            self::STATUS_PENDING,
            self::STATUS_CANCELLED,
            self::STATUS_COMPLETED,
        ];
    }

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getStatusDetailAllowableValues()
    {
        return [
            self::STATUS_DETAIL_REQUEST_EXPIRED,
            self::STATUS_DETAIL_DECLINED,
            self::STATUS_DETAIL_REQUEST_VOIDED,
            self::STATUS_DETAIL_VERIFICATION_FAILED,
            self::STATUS_DETAIL_HOLD_VOIDED,
            self::STATUS_DETAIL_CANCELLED_BY_GUEST,
            self::STATUS_DETAIL_CANCELLED_BY_HOST,
            self::STATUS_DETAIL_CANCELLED_BY_PLATFORM,
            self::STATUS_DETAIL_NO_SHOW,
            self::STATUS_DETAIL_CANCELLED_INVALID_CARD,
        ];
    }

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getPendingReasonAllowableValues()
    {
        return [
            self::PENDING_REASON_HOST_APPROVAL,
            self::PENDING_REASON_GUEST_PAYMENT,
            self::PENDING_REASON_GUEST_VERIFICATION,
        ];
    }

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getSourceAllowableValues()
    {
        return [
            self::SOURCE_AIRBNB,
            self::SOURCE_BOOKING,
            self::SOURCE_VRBO,
            self::SOURCE_TIKET,
            self::SOURCE_DIRECT,
            self::SOURCE_WEBSITE,
            self::SOURCE_OWNER,
            self::SOURCE_OTHER,
        ];
    }

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getPlatformAllowableValues()
    {
        return [
            self::PLATFORM_AIRBNB,
            self::PLATFORM_BOOKING,
            self::PLATFORM_VRBO,
            self::PLATFORM_TIKET,
            self::PLATFORM_DIRECT,
            self::PLATFORM_WEBSITE,
            self::PLATFORM_OWNER,
            self::PLATFORM_OTHER,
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
        $this->setIfExists('account', $data ?? [], null);
        $this->setIfExists('channel_data', $data ?? [], null);
        $this->setIfExists('channel_data_error', $data ?? [], null);
        $this->setIfExists('id', $data ?? [], null);
        $this->setIfExists('listing_id', $data ?? [], null);
        $this->setIfExists('listing_name', $data ?? [], null);
        $this->setIfExists('guest_id', $data ?? [], null);
        $this->setIfExists('check_in', $data ?? [], null);
        $this->setIfExists('check_out', $data ?? [], null);
        $this->setIfExists('check_in_time', $data ?? [], null);
        $this->setIfExists('check_out_time', $data ?? [], null);
        $this->setIfExists('guest_notes', $data ?? [], null);
        $this->setIfExists('conversation_id', $data ?? [], null);
        $this->setIfExists('external_thread_id', $data ?? [], null);
        $this->setIfExists('inquiry_id', $data ?? [], null);
        $this->setIfExists('status', $data ?? [], null);
        $this->setIfExists('status_detail', $data ?? [], null);
        $this->setIfExists('pending_reason', $data ?? [], null);
        $this->setIfExists('respond_by', $data ?? [], null);
        $this->setIfExists('source', $data ?? [], null);
        $this->setIfExists('platform', $data ?? [], null);
        $this->setIfExists('confirmation_code', $data ?? [], null);
        $this->setIfExists('unit', $data ?? [], null);
        $this->setIfExists('pms_reservation_id', $data ?? [], null);
        $this->setIfExists('access_codes', $data ?? [], null);
        $this->setIfExists('suggested_door_code', $data ?? [], null);
        $this->setIfExists('channel_details', $data ?? [], null);
        $this->setIfExists('primary_guest', $data ?? [], null);
        $this->setIfExists('occupancy', $data ?? [], null);
        $this->setIfExists('financials', $data ?? [], null);
        $this->setIfExists('total_price', $data ?? [], null);
        $this->setIfExists('currency', $data ?? [], null);
        $this->setIfExists('guest_details', $data ?? [], null);
        $this->setIfExists('created_at', $data ?? [], null);
        $this->setIfExists('updated_at', $data ?? [], null);
        $this->setIfExists('booked_at', $data ?? [], null);
        $this->setIfExists('guest_name', $data ?? [], null);
        $this->setIfExists('rate_plan', $data ?? [], null);
        $this->setIfExists('sales_channel', $data ?? [], null);
        $this->setIfExists('promotions', $data ?? [], null);
        $this->setIfExists('extra_beds', $data ?? [], null);
        $this->setIfExists('special_requests', $data ?? [], null);
        $this->setIfExists('payment_collection', $data ?? [], null);
        $this->setIfExists('card', $data ?? [], null);
        $this->setIfExists('capabilities', $data ?? [], null);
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

        if ($this->container['id'] === null) {
            $invalidProperties[] = "'id' can't be null";
        }
        if ($this->container['listing_id'] === null) {
            $invalidProperties[] = "'listing_id' can't be null";
        }
        if ($this->container['check_in'] === null) {
            $invalidProperties[] = "'check_in' can't be null";
        }
        if ($this->container['check_out'] === null) {
            $invalidProperties[] = "'check_out' can't be null";
        }
        if ($this->container['status'] === null) {
            $invalidProperties[] = "'status' can't be null";
        }
        $allowedValues = self::getStatusAllowableValues();
        if (!is_null($this->container['status']) && !in_array($this->container['status'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'status', must be one of '%s'",
                $this->container['status'],
                implode("', '", $allowedValues)
            );
        }

        $allowedValues = self::getStatusDetailAllowableValues();
        if (!is_null($this->container['status_detail']) && !in_array($this->container['status_detail'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'status_detail', must be one of '%s'",
                $this->container['status_detail'],
                implode("', '", $allowedValues)
            );
        }

        $allowedValues = self::getPendingReasonAllowableValues();
        if (!is_null($this->container['pending_reason']) && !in_array($this->container['pending_reason'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'pending_reason', must be one of '%s'",
                $this->container['pending_reason'],
                implode("', '", $allowedValues)
            );
        }

        $allowedValues = self::getSourceAllowableValues();
        if (!is_null($this->container['source']) && !in_array($this->container['source'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'source', must be one of '%s'",
                $this->container['source'],
                implode("', '", $allowedValues)
            );
        }

        $allowedValues = self::getPlatformAllowableValues();
        if (!is_null($this->container['platform']) && !in_array($this->container['platform'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'platform', must be one of '%s'",
                $this->container['platform'],
                implode("', '", $allowedValues)
            );
        }

        if ($this->container['confirmation_code'] === null) {
            $invalidProperties[] = "'confirmation_code' can't be null";
        }
        if ($this->container['created_at'] === null) {
            $invalidProperties[] = "'created_at' can't be null";
        }
        if ($this->container['updated_at'] === null) {
            $invalidProperties[] = "'updated_at' can't be null";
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
     * Gets account
     *
     * @return \Repull\Model\RecordAccount|null
     */
    public function getAccount(): ?\Repull\Model\RecordAccount
    {
        return $this->container['account'];
    }

    /**
     * Sets account
     *
     * @param \Repull\Model\RecordAccount|null $account The connected account this reservation belongs to. On the list and on `GET /v1/reservations/{id}`, resolved the same way for every platform. Null when it cannot be resolved.
     *
     * @return $this
     */
    public function setAccount(?\Repull\Model\RecordAccount $account): static
    {
        if (is_null($account)) {
            array_push($this->openAPINullablesSetToNull, 'account');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('account', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['account'] = $account;

        return $this;
    }

    /**
     * Gets channel_data
     *
     * @return mixed|null
     */
    public function getChannelData(): mixed
    {
        return $this->container['channel_data'];
    }

    /**
     * Sets channel_data
     *
     * @param mixed|null $channel_data Only with `?include=channel_data`. The booking as its channel describes it, from the same read as the channel's own endpoint: Airbnb — `GET /v1/channels/airbnb/reservations/{code}` (on the list: a row of `GET /v1/channels/airbnb/reservations`); Booking.com — the reservation as Booking.com returns it (detail only, read live); tiket.com — the rows of `GET /v1/channels/tiket/reservations`; Vrbo / Expedia — their live view (detail only). `null` for a direct booking, a stay that came through a PMS, or (on the list) a channel read live.
     *
     * @return $this
     */
    public function setChannelData(mixed $channel_data): static
    {
        if (is_null($channel_data)) {
            array_push($this->openAPINullablesSetToNull, 'channel_data');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('channel_data', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['channel_data'] = $channel_data;

        return $this;
    }

    /**
     * Gets channel_data_error
     *
     * @return \Repull\Model\ReservationChannelDataError|null
     */
    public function getChannelDataError(): ?\Repull\Model\ReservationChannelDataError
    {
        return $this->container['channel_data_error'];
    }

    /**
     * Sets channel_data_error
     *
     * @param \Repull\Model\ReservationChannelDataError|null $channel_data_error channel_data_error
     *
     * @return $this
     */
    public function setChannelDataError(?\Repull\Model\ReservationChannelDataError $channel_data_error): static
    {
        if (is_null($channel_data_error)) {
            throw new InvalidArgumentException('non-nullable channel_data_error cannot be null');
        }
        $this->container['channel_data_error'] = $channel_data_error;

        return $this;
    }

    /**
     * Gets id
     *
     * @return string
     */
    public function getId(): string
    {
        return $this->container['id'];
    }

    /**
     * Sets id
     *
     * @param string $id Internal Repull reservation ID
     *
     * @return $this
     */
    public function setId(string $id): static
    {
        if (is_null($id)) {
            throw new InvalidArgumentException('non-nullable id cannot be null');
        }
        $this->container['id'] = $id;

        return $this;
    }

    /**
     * Gets listing_id
     *
     * @return string
     */
    public function getListingId(): string
    {
        return $this->container['listing_id'];
    }

    /**
     * Sets listing_id
     *
     * @param string $listing_id Internal Repull listing ID this reservation is on.
     *
     * @return $this
     */
    public function setListingId(string $listing_id): static
    {
        if (is_null($listing_id)) {
            throw new InvalidArgumentException('non-nullable listing_id cannot be null');
        }
        $this->container['listing_id'] = $listing_id;

        return $this;
    }

    /**
     * Gets listing_name
     *
     * @return string|null
     */
    public function getListingName(): ?string
    {
        return $this->container['listing_name'];
    }

    /**
     * Sets listing_name
     *
     * @param string|null $listing_name Name of the listing this reservation is on, so a report or message can name it without a second lookup.
     *
     * @return $this
     */
    public function setListingName(?string $listing_name): static
    {
        if (is_null($listing_name)) {
            array_push($this->openAPINullablesSetToNull, 'listing_name');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('listing_name', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['listing_name'] = $listing_name;

        return $this;
    }

    /**
     * Gets guest_id
     *
     * @return string|null
     * @deprecated
     */
    public function getGuestId(): ?string
    {
        return $this->container['guest_id'];
    }

    /**
     * Sets guest_id
     *
     * @param string|null $guest_id DEPRECATED — use `primaryGuest.id`. Internal Repull guest ID. Kept populated for back-compat.
     *
     * @return $this
     * @deprecated
     */
    public function setGuestId(?string $guest_id): static
    {
        if (is_null($guest_id)) {
            throw new InvalidArgumentException('non-nullable guest_id cannot be null');
        }
        $this->container['guest_id'] = $guest_id;

        return $this;
    }

    /**
     * Gets check_in
     *
     * @return \DateTime
     */
    public function getCheckIn(): \DateTime
    {
        return $this->container['check_in'];
    }

    /**
     * Sets check_in
     *
     * @param \DateTime $check_in check_in
     *
     * @return $this
     */
    public function setCheckIn(\DateTime $check_in): static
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
     * @return \DateTime
     */
    public function getCheckOut(): \DateTime
    {
        return $this->container['check_out'];
    }

    /**
     * Sets check_out
     *
     * @param \DateTime $check_out check_out
     *
     * @return $this
     */
    public function setCheckOut(\DateTime $check_out): static
    {
        if (is_null($check_out)) {
            throw new InvalidArgumentException('non-nullable check_out cannot be null');
        }
        $this->container['check_out'] = $check_out;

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
     * @param string|null $check_in_time Local check-in time for this stay, `HH:MM` on a 24-hour clock in the **property's own timezone** — not UTC. Usually inherited from the listing policy, overridden per reservation where an early check-in was agreed. `null` when unknown. This is the same field `PATCH /v1/reservations/{id}` writes.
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
     * @param string|null $check_out_time Local check-out time for this stay, `HH:MM` on a 24-hour clock in the property's own timezone. Pair with `checkOut` to schedule the turnover clean. `null` when unknown. This is the same field `PATCH /v1/reservations/{id}` writes.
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
     * @param string|null $guest_notes What the guest wrote with the booking, as the channel sent it. Booking.com puts the estimated arrival time and special requests here; on a Booking.com Request to Book (or inquiry) it is the message the guest asked with. Free text, never parsed. `null` when the guest left none.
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
     * @param string $status Lifecycle status. The API normalises a multi-decade internal taxonomy down to these four buckets, so the value you receive is always one of the enum constants. `completed` is derived from `checkOut < today`. A `pending` booking request the channel already let lapse — Airbnb, Vrbo and Booking.com expire an unanswered request 24 hours after the guest asks, Booking.com gives the guest 24 hours to book an inquiry the host approved, and no request can be answered once its check-in has passed — is reported as `cancelled` with `statusDetail: \"request_expired\"`, even when the channel never told us. Every `cancelled` reservation says how it ended in `statusDetail` when the channel tells us.
     *
     * @return $this
     */
    public function setStatus(string $status): static
    {
        if (is_null($status)) {
            throw new InvalidArgumentException('non-nullable status cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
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
     * @param string|null $status_detail On a `cancelled` reservation: how it ended. `no_show` — the host reported a no-show (`POST /v1/reservations/{id}/no-show`); Booking.com released the room and the booking cannot change any more. `cancelled_invalid_card` — the booking was cancelled because the guest's card was invalid (`POST /v1/reservations/{id}/invalid-card` with `cancel: true`). `request_expired` — a booking request nobody answered in time (the channel's 24-hour window passed — Airbnb, Vrbo, Booking.com — or the check-in did), whether the channel reported it or we derived it. `declined` — the host declined the request. `request_voided` — the request was withdrawn or voided before anyone answered it. `verification_failed` — the guest failed Airbnb's identity verification. `hold_voided` — Airbnb voided a booking it was holding for the guest's payment or verification. `cancelled_by_guest` / `cancelled_by_host` / `cancelled_by_platform` — a booking cancelled by that party (`platform` is the channel itself, e.g. Airbnb support). Matches what the webhooks report for the same change. Absent on every other status, and on a cancellation whose channel gives no reason.
     *
     * @return $this
     */
    public function setStatusDetail(?string $status_detail): static
    {
        if (is_null($status_detail)) {
            throw new InvalidArgumentException('non-nullable status_detail cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['status_detail'] = $status_detail;

        return $this;
    }

    /**
     * Gets pending_reason
     *
     * @return string|null
     */
    public function getPendingReason(): ?string
    {
        return $this->container['pending_reason'];
    }

    /**
     * Sets pending_reason
     *
     * @param string|null $pending_reason Why a `pending` reservation is pending — who has to act next. `host_approval`: a booking request the host must accept or decline (see `respondBy`). `guest_payment`: Airbnb is waiting for the guest to pay, or the host approved a Booking.com inquiry and the guest has 24 hours to book (it reads `cancelled` / `request_expired` after that). `guest_verification`: Airbnb is holding the booking while the guest completes identity verification. The last two need no action from the host, and no `respondBy` is reported for them. Present only while `status` is `pending`; when it changes you receive `reservation.updated` with the previous raw status in `previousAttributes.status`, even if `status` stays `pending`.
     *
     * @return $this
     */
    public function setPendingReason(?string $pending_reason): static
    {
        if (is_null($pending_reason)) {
            throw new InvalidArgumentException('non-nullable pending_reason cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['pending_reason'] = $pending_reason;

        return $this;
    }

    /**
     * Gets respond_by
     *
     * @return \DateTime|null
     */
    public function getRespondBy(): ?\DateTime
    {
        return $this->container['respond_by'];
    }

    /**
     * Sets respond_by
     *
     * @param \DateTime|null $respond_by On a `pending` Airbnb, Vrbo or Booking.com booking request (`pendingReason: host_approval`) that can still be answered: when it lapses (24 hours after the guest asked; on Booking.com, Booking's own request time). Accept or decline before then with `POST /v1/reservations/{id}/accept` / `/decline`. Absent on every other reservation, including bookings held for the guest's payment or verification — those have no host deadline.
     *
     * @return $this
     */
    public function setRespondBy(?\DateTime $respond_by): static
    {
        if (is_null($respond_by)) {
            throw new InvalidArgumentException('non-nullable respond_by cannot be null');
        }
        $this->container['respond_by'] = $respond_by;

        return $this;
    }

    /**
     * Gets source
     *
     * @return string|null
     */
    public function getSource(): ?string
    {
        return $this->container['source'];
    }

    /**
     * Sets source
     *
     * @param string|null $source Booking source / channel. Lowercase. May be null on legacy rows. Booking.com reservations are `booking`. Canonical name as of 2026-05; `platform` is kept as an alias.
     *
     * @return $this
     */
    public function setSource(?string $source): static
    {
        if (is_null($source)) {
            array_push($this->openAPINullablesSetToNull, 'source');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('source', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['source'] = $source;

        return $this;
    }

    /**
     * Gets platform
     *
     * @return string|null
     * @deprecated
     */
    public function getPlatform(): ?string
    {
        return $this->container['platform'];
    }

    /**
     * Sets platform
     *
     * @param string|null $platform DEPRECATED alias for `source`. Same value, kept for back-compat.
     *
     * @return $this
     * @deprecated
     */
    public function setPlatform(?string $platform): static
    {
        if (is_null($platform)) {
            array_push($this->openAPINullablesSetToNull, 'platform');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('platform', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['platform'] = $platform;

        return $this;
    }

    /**
     * Gets confirmation_code
     *
     * @return string
     */
    public function getConfirmationCode(): string
    {
        return $this->container['confirmation_code'];
    }

    /**
     * Sets confirmation_code
     *
     * @param string $confirmation_code Channel-side confirmation code (Airbnb HMxxx, Booking.com numeric, etc.).
     *
     * @return $this
     */
    public function setConfirmationCode(string $confirmation_code): static
    {
        if (is_null($confirmation_code)) {
            throw new InvalidArgumentException('non-nullable confirmation_code cannot be null');
        }
        $this->container['confirmation_code'] = $confirmation_code;

        return $this;
    }

    /**
     * Gets unit
     *
     * @return \Repull\Model\ReservationUnit|null
     */
    public function getUnit(): ?\Repull\Model\ReservationUnit
    {
        return $this->container['unit'];
    }

    /**
     * Sets unit
     *
     * @param \Repull\Model\ReservationUnit|null $unit unit
     *
     * @return $this
     */
    public function setUnit(?\Repull\Model\ReservationUnit $unit): static
    {
        if (is_null($unit)) {
            array_push($this->openAPINullablesSetToNull, 'unit');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('unit', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['unit'] = $unit;

        return $this;
    }

    /**
     * Gets pms_reservation_id
     *
     * @return string|null
     */
    public function getPmsReservationId(): ?string
    {
        return $this->container['pms_reservation_id'];
    }

    /**
     * Sets pms_reservation_id
     *
     * @param string|null $pms_reservation_id The PMS's own id for this reservation (for example Guesty's reservation `_id`), so you can look it up in the PMS. `null` when the reservation did not come from a PMS.
     *
     * @return $this
     */
    public function setPmsReservationId(?string $pms_reservation_id): static
    {
        if (is_null($pms_reservation_id)) {
            array_push($this->openAPINullablesSetToNull, 'pms_reservation_id');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('pms_reservation_id', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['pms_reservation_id'] = $pms_reservation_id;

        return $this;
    }

    /**
     * Gets access_codes
     *
     * @return \Repull\Model\ReservationAccessCode[]|null
     */
    public function getAccessCodes(): ?array
    {
        return $this->container['access_codes'];
    }

    /**
     * Sets access_codes
     *
     * @param \Repull\Model\ReservationAccessCode[]|null $access_codes Door codes for the stay from the PMS's lock manager (today: Guesty Locks Manager), refreshed about every 30 minutes for stays checking in within 14 days that have not checked out. `null` when the reservation's codes are not read from a PMS. `[]` when they are and there is none yet, and for a cancelled stay.
     *
     * @return $this
     */
    public function setAccessCodes(?array $access_codes): static
    {
        if (is_null($access_codes)) {
            array_push($this->openAPINullablesSetToNull, 'access_codes');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('access_codes', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['access_codes'] = $access_codes;

        return $this;
    }

    /**
     * Gets suggested_door_code
     *
     * @return string|null
     */
    public function getSuggestedDoorCode(): ?string
    {
        return $this->container['suggested_door_code'];
    }

    /**
     * Sets suggested_door_code
     *
     * @param string|null $suggested_door_code Airbnb reservations only, when Airbnb sends it: the door code Airbnb suggests — the last 4 digits of the booker's verified phone number, or random digits when there is none. Use it instead of deriving a code from the guest's phone, which Airbnb no longer shares. Omitted on every other reservation.
     *
     * @return $this
     */
    public function setSuggestedDoorCode(?string $suggested_door_code): static
    {
        if (is_null($suggested_door_code)) {
            throw new InvalidArgumentException('non-nullable suggested_door_code cannot be null');
        }
        $this->container['suggested_door_code'] = $suggested_door_code;

        return $this;
    }

    /**
     * Gets channel_details
     *
     * @return \Repull\Model\ReservationChannelDetails|null
     */
    public function getChannelDetails(): ?\Repull\Model\ReservationChannelDetails
    {
        return $this->container['channel_details'];
    }

    /**
     * Sets channel_details
     *
     * @param \Repull\Model\ReservationChannelDetails|null $channel_details channel_details
     *
     * @return $this
     */
    public function setChannelDetails(?\Repull\Model\ReservationChannelDetails $channel_details): static
    {
        if (is_null($channel_details)) {
            throw new InvalidArgumentException('non-nullable channel_details cannot be null');
        }
        $this->container['channel_details'] = $channel_details;

        return $this;
    }

    /**
     * Gets primary_guest
     *
     * @return \Repull\Model\ReservationPrimaryGuest|null
     */
    public function getPrimaryGuest(): ?\Repull\Model\ReservationPrimaryGuest
    {
        return $this->container['primary_guest'];
    }

    /**
     * Sets primary_guest
     *
     * @param \Repull\Model\ReservationPrimaryGuest|null $primary_guest Inline guest summary. May be undefined for owner-blocks / pre-arrival rows.
     *
     * @return $this
     */
    public function setPrimaryGuest(?\Repull\Model\ReservationPrimaryGuest $primary_guest): static
    {
        if (is_null($primary_guest)) {
            throw new InvalidArgumentException('non-nullable primary_guest cannot be null');
        }
        $this->container['primary_guest'] = $primary_guest;

        return $this;
    }

    /**
     * Gets occupancy
     *
     * @return \Repull\Model\ReservationOccupancy|null
     */
    public function getOccupancy(): ?\Repull\Model\ReservationOccupancy
    {
        return $this->container['occupancy'];
    }

    /**
     * Sets occupancy
     *
     * @param \Repull\Model\ReservationOccupancy|null $occupancy Normalized guest counts. May be undefined when the source channel did not provide counts.
     *
     * @return $this
     */
    public function setOccupancy(?\Repull\Model\ReservationOccupancy $occupancy): static
    {
        if (is_null($occupancy)) {
            throw new InvalidArgumentException('non-nullable occupancy cannot be null');
        }
        $this->container['occupancy'] = $occupancy;

        return $this;
    }

    /**
     * Gets financials
     *
     * @return \Repull\Model\ReservationFinancials|null
     */
    public function getFinancials(): ?\Repull\Model\ReservationFinancials
    {
        return $this->container['financials'];
    }

    /**
     * Sets financials
     *
     * @param \Repull\Model\ReservationFinancials|null $financials Normalized money block. Always populated for paid reservations.
     *
     * @return $this
     */
    public function setFinancials(?\Repull\Model\ReservationFinancials $financials): static
    {
        if (is_null($financials)) {
            throw new InvalidArgumentException('non-nullable financials cannot be null');
        }
        $this->container['financials'] = $financials;

        return $this;
    }

    /**
     * Gets total_price
     *
     * @return string|null
     * @deprecated
     */
    public function getTotalPrice(): ?string
    {
        return $this->container['total_price'];
    }

    /**
     * Sets total_price
     *
     * @param string|null $total_price DEPRECATED — use `financials.totalPrice` (a number). Decimal-as-string (precision 10, scale 2) kept for back-compat.
     *
     * @return $this
     * @deprecated
     */
    public function setTotalPrice(?string $total_price): static
    {
        if (is_null($total_price)) {
            throw new InvalidArgumentException('non-nullable total_price cannot be null');
        }
        $this->container['total_price'] = $total_price;

        return $this;
    }

    /**
     * Gets currency
     *
     * @return string|null
     * @deprecated
     */
    public function getCurrency(): ?string
    {
        return $this->container['currency'];
    }

    /**
     * Sets currency
     *
     * @param string|null $currency DEPRECATED — use `financials.currency`. ISO 4217 currency code.
     *
     * @return $this
     * @deprecated
     */
    public function setCurrency(?string $currency): static
    {
        if (is_null($currency)) {
            throw new InvalidArgumentException('non-nullable currency cannot be null');
        }
        $this->container['currency'] = $currency;

        return $this;
    }

    /**
     * Gets guest_details
     *
     * @return array<string,mixed>|null
     * @deprecated
     */
    public function getGuestDetails(): ?array
    {
        return $this->container['guest_details'];
    }

    /**
     * Sets guest_details
     *
     * @param array<string,mixed>|null $guest_details DEPRECATED — use `occupancy` for normalized counts and `primaryGuest` for guest identity. Raw guest details from the source channel; shape varies by platform.
     *
     * @return $this
     * @deprecated
     */
    public function setGuestDetails(?array $guest_details): static
    {
        if (is_null($guest_details)) {
            throw new InvalidArgumentException('non-nullable guest_details cannot be null');
        }
        $this->container['guest_details'] = $guest_details;

        return $this;
    }

    /**
     * Gets created_at
     *
     * @return \DateTime
     */
    public function getCreatedAt(): \DateTime
    {
        return $this->container['created_at'];
    }

    /**
     * Sets created_at
     *
     * @param \DateTime $created_at When the reservation row was created in Repull (not the booking-on-channel timestamp).
     *
     * @return $this
     */
    public function setCreatedAt(\DateTime $created_at): static
    {
        if (is_null($created_at)) {
            throw new InvalidArgumentException('non-nullable created_at cannot be null');
        }
        $this->container['created_at'] = $created_at;

        return $this;
    }

    /**
     * Gets updated_at
     *
     * @return \DateTime
     */
    public function getUpdatedAt(): \DateTime
    {
        return $this->container['updated_at'];
    }

    /**
     * Sets updated_at
     *
     * @param \DateTime $updated_at Last time this reservation was modified (dates, status, price, or guest details). Advances on every amendment or cancellation — poll or compare this value to reconcile changes instead of fingerprinting individual fields.
     *
     * @return $this
     */
    public function setUpdatedAt(\DateTime $updated_at): static
    {
        if (is_null($updated_at)) {
            throw new InvalidArgumentException('non-nullable updated_at cannot be null');
        }
        $this->container['updated_at'] = $updated_at;

        return $this;
    }

    /**
     * Gets booked_at
     *
     * @return \DateTime|null
     */
    public function getBookedAt(): ?\DateTime
    {
        return $this->container['booked_at'];
    }

    /**
     * Sets booked_at
     *
     * @param \DateTime|null $booked_at When the booking was made on the source channel (when reported by the channel).
     *
     * @return $this
     */
    public function setBookedAt(?\DateTime $booked_at): static
    {
        if (is_null($booked_at)) {
            array_push($this->openAPINullablesSetToNull, 'booked_at');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('booked_at', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['booked_at'] = $booked_at;

        return $this;
    }

    /**
     * Gets guest_name
     *
     * @return string|null
     */
    public function getGuestName(): ?string
    {
        return $this->container['guest_name'];
    }

    /**
     * Sets guest_name
     *
     * @param string|null $guest_name Pre-resolved display name (`firstName lastName`) from the joined guest row. Undefined when no first name is available.
     *
     * @return $this
     */
    public function setGuestName(?string $guest_name): static
    {
        if (is_null($guest_name)) {
            array_push($this->openAPINullablesSetToNull, 'guest_name');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('guest_name', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['guest_name'] = $guest_name;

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
     * @param \Repull\Model\ReservationBookingRatePlan|null $rate_plan The rate plan the booking was sold on, with what it includes. `null` when the channel did not state it. Filled for Booking.com reservations that carry their rate plan (`benefits` is then `[]`), and whenever the channel stated a meal plan (`mealPlan`: Booking.com, Expedia, bookings through Cloudbeds) — then `id` and `name` may be null. `financials.ratePlan` keeps serving the id and name.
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
     * @param \Repull\Model\ReservationSalesChannel|null $sales_channel The channel's own sales sub-channel the booking came through (e.g. its mobile app). Not the platform — that is `source`. `null` when the channel does not report one.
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
     * @param \Repull\Model\ReservationPromotion[]|null $promotions Promotions the channel applied to the booking. `[]` when none were applied or the channel does not report them. For the discount amounts see `financials.host.discounts`.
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
     * @param \Repull\Model\ReservationExtraBeds|null $extra_beds Extra beds booked with the stay, and their charge. `null` when none were booked or the channel does not report them.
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
     * @param string[]|null $special_requests The guest's special requests as separate items (e.g. `Non-smoking room`, `Late check-in`), when the channel sends them as a list. `[]` otherwise. Free-text remarks stay in `guestNotes`.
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
     * @param \Repull\Model\ReservationPaymentCollection|null $payment_collection Who collects the guest's payment, and the virtual card the channel pays with. Filled for Expedia reservations paid by an Expedia virtual card (Expedia Collect → `channel` with the card's summary; the full card is at `virtualCard.detailsUrl`) and Booking.com reservations (Payments by Booking.com or a virtual card → `channel`; paid to the property → `property`; a virtual card's fields are `null` when Booking.com did not share its details). `null` when the channel did not state it.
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
     * @param \Repull\Model\VaultCard|null $card Only for workspaces with the card vault on (`PATCH /v1/workspace/settings`); absent otherwise. The card stored on the reservation, masked, with its token: show it once with `POST /v1/cards/{token}/reveal`, wipe it with `DELETE /v1/cards/{token}`. Never the number or security code. `null` when the reservation has no stored card.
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
     * Gets capabilities
     *
     * @return \Repull\Model\ReservationActionCapabilities|null
     */
    public function getCapabilities(): ?\Repull\Model\ReservationActionCapabilities
    {
        return $this->container['capabilities'];
    }

    /**
     * Sets capabilities
     *
     * @param \Repull\Model\ReservationActionCapabilities|null $capabilities Only on `GET /v1/reservations/{id}` (absent on list rows and webhooks): which reservation actions work on it right now, and when the window-bound ones open and close.
     *
     * @return $this
     */
    public function setCapabilities(?\Repull\Model\ReservationActionCapabilities $capabilities): static
    {
        if (is_null($capabilities)) {
            throw new InvalidArgumentException('non-nullable capabilities cannot be null');
        }
        $this->container['capabilities'] = $capabilities;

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


