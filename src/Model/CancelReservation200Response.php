<?php
/**
 * CancelReservation200Response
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
 * CancelReservation200Response Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class CancelReservation200Response implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'cancel_reservation_200_response';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'id' => 'string',
        'confirmation_code' => 'string',
        'listing_id' => 'string',
        'status' => 'string',
        'channel_cancelled' => 'bool',
        'check_in' => '\DateTime',
        'check_out' => '\DateTime',
        'updated_at' => 'string',
        'already_cancelled' => 'bool',
        'cancelled_in' => 'string',
        'reason_code' => 'string',
        'channel_status' => 'string',
        'dry_run' => 'bool',
        'would_cancel_in' => 'string',
        'refusal' => '\Repull\Model\CancelReservation200ResponseRefusal',
        'channel' => 'string',
        'cancellation_policy' => 'string',
        'payout_at_stake' => '\Repull\Model\CancelReservation200ResponsePayoutAtStake',
        'host_penalty' => 'object',
        'note' => 'string',
        'channel_booking' => '\Repull\Model\CancelReservation200ResponseChannelBooking',
        'pms' => '\Repull\Model\ReservationPmsOutcome'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'id' => null,
        'confirmation_code' => null,
        'listing_id' => null,
        'status' => null,
        'channel_cancelled' => null,
        'check_in' => 'date',
        'check_out' => 'date',
        'updated_at' => null,
        'already_cancelled' => null,
        'cancelled_in' => null,
        'reason_code' => null,
        'channel_status' => null,
        'dry_run' => null,
        'would_cancel_in' => null,
        'refusal' => null,
        'channel' => null,
        'cancellation_policy' => null,
        'payout_at_stake' => null,
        'host_penalty' => null,
        'note' => null,
        'channel_booking' => null,
        'pms' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'id' => false,
        'confirmation_code' => true,
        'listing_id' => true,
        'status' => false,
        'channel_cancelled' => false,
        'check_in' => true,
        'check_out' => true,
        'updated_at' => true,
        'already_cancelled' => false,
        'cancelled_in' => false,
        'reason_code' => false,
        'channel_status' => true,
        'dry_run' => false,
        'would_cancel_in' => true,
        'refusal' => true,
        'channel' => true,
        'cancellation_policy' => true,
        'payout_at_stake' => false,
        'host_penalty' => true,
        'note' => false,
        'channel_booking' => false,
        'pms' => false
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
        'confirmation_code' => 'confirmationCode',
        'listing_id' => 'listingId',
        'status' => 'status',
        'channel_cancelled' => 'channelCancelled',
        'check_in' => 'checkIn',
        'check_out' => 'checkOut',
        'updated_at' => 'updatedAt',
        'already_cancelled' => 'alreadyCancelled',
        'cancelled_in' => 'cancelledIn',
        'reason_code' => 'reasonCode',
        'channel_status' => 'channelStatus',
        'dry_run' => 'dryRun',
        'would_cancel_in' => 'wouldCancelIn',
        'refusal' => 'refusal',
        'channel' => 'channel',
        'cancellation_policy' => 'cancellationPolicy',
        'payout_at_stake' => 'payoutAtStake',
        'host_penalty' => 'hostPenalty',
        'note' => 'note',
        'channel_booking' => 'channelBooking',
        'pms' => 'pms'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'id' => 'setId',
        'confirmation_code' => 'setConfirmationCode',
        'listing_id' => 'setListingId',
        'status' => 'setStatus',
        'channel_cancelled' => 'setChannelCancelled',
        'check_in' => 'setCheckIn',
        'check_out' => 'setCheckOut',
        'updated_at' => 'setUpdatedAt',
        'already_cancelled' => 'setAlreadyCancelled',
        'cancelled_in' => 'setCancelledIn',
        'reason_code' => 'setReasonCode',
        'channel_status' => 'setChannelStatus',
        'dry_run' => 'setDryRun',
        'would_cancel_in' => 'setWouldCancelIn',
        'refusal' => 'setRefusal',
        'channel' => 'setChannel',
        'cancellation_policy' => 'setCancellationPolicy',
        'payout_at_stake' => 'setPayoutAtStake',
        'host_penalty' => 'setHostPenalty',
        'note' => 'setNote',
        'channel_booking' => 'setChannelBooking',
        'pms' => 'setPms'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'id' => 'getId',
        'confirmation_code' => 'getConfirmationCode',
        'listing_id' => 'getListingId',
        'status' => 'getStatus',
        'channel_cancelled' => 'getChannelCancelled',
        'check_in' => 'getCheckIn',
        'check_out' => 'getCheckOut',
        'updated_at' => 'getUpdatedAt',
        'already_cancelled' => 'getAlreadyCancelled',
        'cancelled_in' => 'getCancelledIn',
        'reason_code' => 'getReasonCode',
        'channel_status' => 'getChannelStatus',
        'dry_run' => 'getDryRun',
        'would_cancel_in' => 'getWouldCancelIn',
        'refusal' => 'getRefusal',
        'channel' => 'getChannel',
        'cancellation_policy' => 'getCancellationPolicy',
        'payout_at_stake' => 'getPayoutAtStake',
        'host_penalty' => 'getHostPenalty',
        'note' => 'getNote',
        'channel_booking' => 'getChannelBooking',
        'pms' => 'getPms'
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

    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_CANCELLATION_REQUESTED = 'cancellation_requested';
    public const CANCELLED_IN_REPULL = 'repull';
    public const CANCELLED_IN_AIRBNB = 'airbnb';
    public const REASON_CODE_CALENDAR_CONFLICT = 'calendar_conflict';
    public const REASON_CODE_MAINTENANCE_ISSUE = 'maintenance_issue';
    public const REASON_CODE_UNABLE_TO_HOST = 'unable_to_host';
    public const REASON_CODE_OTHER = 'other';
    public const WOULD_CANCEL_IN_AIRBNB = 'airbnb';
    public const WOULD_CANCEL_IN_PMS = 'pms';
    public const WOULD_CANCEL_IN_REPULL = 'repull';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getStatusAllowableValues()
    {
        return [
            self::STATUS_CANCELLED,
            self::STATUS_CANCELLATION_REQUESTED,
        ];
    }

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getCancelledInAllowableValues()
    {
        return [
            self::CANCELLED_IN_REPULL,
            self::CANCELLED_IN_AIRBNB,
        ];
    }

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getReasonCodeAllowableValues()
    {
        return [
            self::REASON_CODE_CALENDAR_CONFLICT,
            self::REASON_CODE_MAINTENANCE_ISSUE,
            self::REASON_CODE_UNABLE_TO_HOST,
            self::REASON_CODE_OTHER,
        ];
    }

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getWouldCancelInAllowableValues()
    {
        return [
            self::WOULD_CANCEL_IN_AIRBNB,
            self::WOULD_CANCEL_IN_PMS,
            self::WOULD_CANCEL_IN_REPULL,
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
        $this->setIfExists('id', $data ?? [], null);
        $this->setIfExists('confirmation_code', $data ?? [], null);
        $this->setIfExists('listing_id', $data ?? [], null);
        $this->setIfExists('status', $data ?? [], null);
        $this->setIfExists('channel_cancelled', $data ?? [], null);
        $this->setIfExists('check_in', $data ?? [], null);
        $this->setIfExists('check_out', $data ?? [], null);
        $this->setIfExists('updated_at', $data ?? [], null);
        $this->setIfExists('already_cancelled', $data ?? [], null);
        $this->setIfExists('cancelled_in', $data ?? [], null);
        $this->setIfExists('reason_code', $data ?? [], null);
        $this->setIfExists('channel_status', $data ?? [], null);
        $this->setIfExists('dry_run', $data ?? [], null);
        $this->setIfExists('would_cancel_in', $data ?? [], null);
        $this->setIfExists('refusal', $data ?? [], null);
        $this->setIfExists('channel', $data ?? [], null);
        $this->setIfExists('cancellation_policy', $data ?? [], null);
        $this->setIfExists('payout_at_stake', $data ?? [], null);
        $this->setIfExists('host_penalty', $data ?? [], null);
        $this->setIfExists('note', $data ?? [], null);
        $this->setIfExists('channel_booking', $data ?? [], null);
        $this->setIfExists('pms', $data ?? [], null);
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

        $allowedValues = self::getStatusAllowableValues();
        if (!is_null($this->container['status']) && !in_array($this->container['status'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'status', must be one of '%s'",
                $this->container['status'],
                implode("', '", $allowedValues)
            );
        }

        $allowedValues = self::getCancelledInAllowableValues();
        if (!is_null($this->container['cancelled_in']) && !in_array($this->container['cancelled_in'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'cancelled_in', must be one of '%s'",
                $this->container['cancelled_in'],
                implode("', '", $allowedValues)
            );
        }

        $allowedValues = self::getReasonCodeAllowableValues();
        if (!is_null($this->container['reason_code']) && !in_array($this->container['reason_code'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'reason_code', must be one of '%s'",
                $this->container['reason_code'],
                implode("', '", $allowedValues)
            );
        }

        $allowedValues = self::getWouldCancelInAllowableValues();
        if (!is_null($this->container['would_cancel_in']) && !in_array($this->container['would_cancel_in'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'would_cancel_in', must be one of '%s'",
                $this->container['would_cancel_in'],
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
     * Gets id
     *
     * @return string|null
     */
    public function getId(): ?string
    {
        return $this->container['id'];
    }

    /**
     * Sets id
     *
     * @param string|null $id id
     *
     * @return $this
     */
    public function setId(?string $id): static
    {
        if (is_null($id)) {
            throw new InvalidArgumentException('non-nullable id cannot be null');
        }
        $this->container['id'] = $id;

        return $this;
    }

    /**
     * Gets confirmation_code
     *
     * @return string|null
     */
    public function getConfirmationCode(): ?string
    {
        return $this->container['confirmation_code'];
    }

    /**
     * Sets confirmation_code
     *
     * @param string|null $confirmation_code confirmation_code
     *
     * @return $this
     */
    public function setConfirmationCode(?string $confirmation_code): static
    {
        if (is_null($confirmation_code)) {
            array_push($this->openAPINullablesSetToNull, 'confirmation_code');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('confirmation_code', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['confirmation_code'] = $confirmation_code;

        return $this;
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
            array_push($this->openAPINullablesSetToNull, 'listing_id');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('listing_id', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['listing_id'] = $listing_id;

        return $this;
    }

    /**
     * Gets status
     *
     * @return string|null
     */
    public function getStatus(): ?string
    {
        return $this->container['status'];
    }

    /**
     * Sets status
     *
     * @param string|null $status `cancelled`, or — on a host cancellation on Airbnb (`cancelledIn: \"airbnb\"`) — `cancellation_requested`: Airbnb took it and the reservation reads `cancelled` once Airbnb's notification lands.
     *
     * @return $this
     */
    public function setStatus(?string $status): static
    {
        if (is_null($status)) {
            throw new InvalidArgumentException('non-nullable status cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['status'] = $status;

        return $this;
    }

    /**
     * Gets channel_cancelled
     *
     * @return bool|null
     */
    public function getChannelCancelled(): ?bool
    {
        return $this->container['channel_cancelled'];
    }

    /**
     * Sets channel_cancelled
     *
     * @param bool|null $channel_cancelled With `cancelledIn: \"airbnb\"`: the channel accepted the cancellation.
     *
     * @return $this
     */
    public function setChannelCancelled(?bool $channel_cancelled): static
    {
        if (is_null($channel_cancelled)) {
            throw new InvalidArgumentException('non-nullable channel_cancelled cannot be null');
        }
        $this->container['channel_cancelled'] = $channel_cancelled;

        return $this;
    }

    /**
     * Gets check_in
     *
     * @return \DateTime|null
     */
    public function getCheckIn(): ?\DateTime
    {
        return $this->container['check_in'];
    }

    /**
     * Sets check_in
     *
     * @param \DateTime|null $check_in check_in
     *
     * @return $this
     */
    public function setCheckIn(?\DateTime $check_in): static
    {
        if (is_null($check_in)) {
            array_push($this->openAPINullablesSetToNull, 'check_in');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('check_in', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['check_in'] = $check_in;

        return $this;
    }

    /**
     * Gets check_out
     *
     * @return \DateTime|null
     */
    public function getCheckOut(): ?\DateTime
    {
        return $this->container['check_out'];
    }

    /**
     * Sets check_out
     *
     * @param \DateTime|null $check_out check_out
     *
     * @return $this
     */
    public function setCheckOut(?\DateTime $check_out): static
    {
        if (is_null($check_out)) {
            array_push($this->openAPINullablesSetToNull, 'check_out');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('check_out', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['check_out'] = $check_out;

        return $this;
    }

    /**
     * Gets updated_at
     *
     * @return string|null
     */
    public function getUpdatedAt(): ?string
    {
        return $this->container['updated_at'];
    }

    /**
     * Sets updated_at
     *
     * @param string|null $updated_at updated_at
     *
     * @return $this
     */
    public function setUpdatedAt(?string $updated_at): static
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
     * Gets already_cancelled
     *
     * @return bool|null
     */
    public function getAlreadyCancelled(): ?bool
    {
        return $this->container['already_cancelled'];
    }

    /**
     * Sets already_cancelled
     *
     * @param bool|null $already_cancelled Present and true when the reservation was already cancelled.
     *
     * @return $this
     */
    public function setAlreadyCancelled(?bool $already_cancelled): static
    {
        if (is_null($already_cancelled)) {
            throw new InvalidArgumentException('non-nullable already_cancelled cannot be null');
        }
        $this->container['already_cancelled'] = $already_cancelled;

        return $this;
    }

    /**
     * Gets cancelled_in
     *
     * @return string|null
     */
    public function getCancelledIn(): ?string
    {
        return $this->container['cancelled_in'];
    }

    /**
     * Sets cancelled_in
     *
     * @param string|null $cancelled_in `repull`: cancelled in Repull (a direct, website or owner booking, or a channel booking with `scope: \"repull\"`). `airbnb`: cancelled on Airbnb as the host (`reasonCode`); the reservation reads `cancelled` once Airbnb's notification lands. Absent when it was cancelled in a PMS (`pms`).
     *
     * @return $this
     */
    public function setCancelledIn(?string $cancelled_in): static
    {
        if (is_null($cancelled_in)) {
            throw new InvalidArgumentException('non-nullable cancelled_in cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['cancelled_in'] = $cancelled_in;

        return $this;
    }

    /**
     * Gets reason_code
     *
     * @return string|null
     */
    public function getReasonCode(): ?string
    {
        return $this->container['reason_code'];
    }

    /**
     * Sets reason_code
     *
     * @param string|null $reason_code With `cancelledIn: \"airbnb\"`, and on a dry run that sent one: the reason sent to Airbnb.
     *
     * @return $this
     */
    public function setReasonCode(?string $reason_code): static
    {
        if (is_null($reason_code)) {
            throw new InvalidArgumentException('non-nullable reason_code cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['reason_code'] = $reason_code;

        return $this;
    }

    /**
     * Gets channel_status
     *
     * @return string|null
     */
    public function getChannelStatus(): ?string
    {
        return $this->container['channel_status'];
    }

    /**
     * Sets channel_status
     *
     * @param string|null $channel_status With `cancelledIn: \"airbnb\"`: the status Airbnb gave in its answer (e.g. `cancelled_by_host`), or null when it gave none.
     *
     * @return $this
     */
    public function setChannelStatus(?string $channel_status): static
    {
        if (is_null($channel_status)) {
            array_push($this->openAPINullablesSetToNull, 'channel_status');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('channel_status', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['channel_status'] = $channel_status;

        return $this;
    }

    /**
     * Gets dry_run
     *
     * @return bool|null
     */
    public function getDryRun(): ?bool
    {
        return $this->container['dry_run'];
    }

    /**
     * Sets dry_run
     *
     * @param bool|null $dry_run Present (true) on a dry run: nothing was changed. The fields below then describe what would happen; `status`, `listingId`, `checkIn`, `checkOut` and `updatedAt` are absent.
     *
     * @return $this
     */
    public function setDryRun(?bool $dry_run): static
    {
        if (is_null($dry_run)) {
            throw new InvalidArgumentException('non-nullable dry_run cannot be null');
        }
        $this->container['dry_run'] = $dry_run;

        return $this;
    }

    /**
     * Gets would_cancel_in
     *
     * @return string|null
     */
    public function getWouldCancelIn(): ?string
    {
        return $this->container['would_cancel_in'];
    }

    /**
     * Sets would_cancel_in
     *
     * @param string|null $would_cancel_in Dry run: where it would be cancelled; null when it would be refused (`refusal`) or is already cancelled.
     *
     * @return $this
     */
    public function setWouldCancelIn(?string $would_cancel_in): static
    {
        if (is_null($would_cancel_in)) {
            array_push($this->openAPINullablesSetToNull, 'would_cancel_in');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('would_cancel_in', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['would_cancel_in'] = $would_cancel_in;

        return $this;
    }

    /**
     * Gets refusal
     *
     * @return \Repull\Model\CancelReservation200ResponseRefusal|null
     */
    public function getRefusal(): ?\Repull\Model\CancelReservation200ResponseRefusal
    {
        return $this->container['refusal'];
    }

    /**
     * Sets refusal
     *
     * @param \Repull\Model\CancelReservation200ResponseRefusal|null $refusal refusal
     *
     * @return $this
     */
    public function setRefusal(?\Repull\Model\CancelReservation200ResponseRefusal $refusal): static
    {
        if (is_null($refusal)) {
            array_push($this->openAPINullablesSetToNull, 'refusal');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('refusal', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['refusal'] = $refusal;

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
     * @param string|null $channel Dry run: the reservation's channel (`airbnb`, `booking`, `vrbo`, `direct`, …).
     *
     * @return $this
     */
    public function setChannel(?string $channel): static
    {
        if (is_null($channel)) {
            array_push($this->openAPINullablesSetToNull, 'channel');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('channel', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['channel'] = $channel;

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
     * @param string|null $cancellation_policy Dry run: the booking's cancellation policy as the channel stated it.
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
     * Gets payout_at_stake
     *
     * @return \Repull\Model\CancelReservation200ResponsePayoutAtStake|null
     */
    public function getPayoutAtStake(): ?\Repull\Model\CancelReservation200ResponsePayoutAtStake
    {
        return $this->container['payout_at_stake'];
    }

    /**
     * Sets payout_at_stake
     *
     * @param \Repull\Model\CancelReservation200ResponsePayoutAtStake|null $payout_at_stake payout_at_stake
     *
     * @return $this
     */
    public function setPayoutAtStake(?\Repull\Model\CancelReservation200ResponsePayoutAtStake $payout_at_stake): static
    {
        if (is_null($payout_at_stake)) {
            throw new InvalidArgumentException('non-nullable payout_at_stake cannot be null');
        }
        $this->container['payout_at_stake'] = $payout_at_stake;

        return $this;
    }

    /**
     * Gets host_penalty
     *
     * @return object|null
     */
    public function getHostPenalty(): ?object
    {
        return $this->container['host_penalty'];
    }

    /**
     * Sets host_penalty
     *
     * @param object|null $host_penalty Dry run: always null. Airbnb does not preview the host cancellation penalty.
     *
     * @return $this
     */
    public function setHostPenalty(?object $host_penalty): static
    {
        if (is_null($host_penalty)) {
            array_push($this->openAPINullablesSetToNull, 'host_penalty');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('host_penalty', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['host_penalty'] = $host_penalty;

        return $this;
    }

    /**
     * Gets note
     *
     * @return string|null
     */
    public function getNote(): ?string
    {
        return $this->container['note'];
    }

    /**
     * Sets note
     *
     * @param string|null $note Dry run: what the preview means, in words.
     *
     * @return $this
     */
    public function setNote(?string $note): static
    {
        if (is_null($note)) {
            throw new InvalidArgumentException('non-nullable note cannot be null');
        }
        $this->container['note'] = $note;

        return $this;
    }

    /**
     * Gets channel_booking
     *
     * @return \Repull\Model\CancelReservation200ResponseChannelBooking|null
     */
    public function getChannelBooking(): ?\Repull\Model\CancelReservation200ResponseChannelBooking
    {
        return $this->container['channel_booking'];
    }

    /**
     * Sets channel_booking
     *
     * @param \Repull\Model\CancelReservation200ResponseChannelBooking|null $channel_booking channel_booking
     *
     * @return $this
     */
    public function setChannelBooking(?\Repull\Model\CancelReservation200ResponseChannelBooking $channel_booking): static
    {
        if (is_null($channel_booking)) {
            throw new InvalidArgumentException('non-nullable channel_booking cannot be null');
        }
        $this->container['channel_booking'] = $channel_booking;

        return $this;
    }

    /**
     * Gets pms
     *
     * @return \Repull\Model\ReservationPmsOutcome|null
     */
    public function getPms(): ?\Repull\Model\ReservationPmsOutcome
    {
        return $this->container['pms'];
    }

    /**
     * Sets pms
     *
     * @param \Repull\Model\ReservationPmsOutcome|null $pms pms
     *
     * @return $this
     */
    public function setPms(?\Repull\Model\ReservationPmsOutcome $pms): static
    {
        if (is_null($pms)) {
            throw new InvalidArgumentException('non-nullable pms cannot be null');
        }
        $this->container['pms'] = $pms;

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


