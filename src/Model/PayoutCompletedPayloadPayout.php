<?php
/**
 * PayoutCompletedPayloadPayout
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
 * PayoutCompletedPayloadPayout Class Doc Comment
 *
 * @description &#x60;AirbnbTransaction&#x60; when &#x60;platform&#x60; is &#x60;airbnb&#x60;, &#x60;VrboTransaction&#x60; for &#x60;vrbo&#x60;, &#x60;Transaction&#x60; for &#x60;booking&#x60;.
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class PayoutCompletedPayloadPayout implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'PayoutCompletedPayload_payout';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'transaction_id' => 'string',
        'account_id' => 'string',
        'account_name' => 'string',
        'status' => 'string',
        'type' => 'string',
        'is_payout' => 'bool',
        'date' => 'string',
        'currency' => 'string',
        'amount' => 'float',
        'gross_amount' => 'float',
        'fees' => '\Repull\Model\TransactionFees',
        'payout' => '\Repull\Model\TransactionPayout',
        'confirmation_code' => 'string',
        'reservation_id' => 'string',
        'listing_id' => 'string',
        'listing_name' => 'string',
        'on_inactive_listing' => 'bool',
        'collapsed_line_count' => 'int',
        'guest_name' => 'string',
        'nights' => 'int',
        'reservation_start_date' => '\DateTime',
        'description' => 'string',
        'reference' => 'string',
        'unavailable_fields' => 'string[]',
        'synced_at' => '\DateTime',
        'vrbo_listing_number' => 'string',
        'upcoming_status' => 'string',
        'platform' => 'string',
        'account' => '\Repull\Model\RecordAccount',
        'details' => '\Repull\Model\TransactionDetails',
        'booking_payments_api' => '\Repull\Model\TransactionBookingPaymentsApi'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'transaction_id' => null,
        'account_id' => null,
        'account_name' => null,
        'status' => null,
        'type' => null,
        'is_payout' => null,
        'date' => null,
        'currency' => null,
        'amount' => null,
        'gross_amount' => null,
        'fees' => null,
        'payout' => null,
        'confirmation_code' => null,
        'reservation_id' => null,
        'listing_id' => null,
        'listing_name' => null,
        'on_inactive_listing' => null,
        'collapsed_line_count' => null,
        'guest_name' => null,
        'nights' => null,
        'reservation_start_date' => 'date',
        'description' => null,
        'reference' => null,
        'unavailable_fields' => null,
        'synced_at' => 'date-time',
        'vrbo_listing_number' => null,
        'upcoming_status' => null,
        'platform' => null,
        'account' => null,
        'details' => null,
        'booking_payments_api' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'transaction_id' => true,
        'account_id' => true,
        'account_name' => true,
        'status' => true,
        'type' => true,
        'is_payout' => false,
        'date' => true,
        'currency' => true,
        'amount' => true,
        'gross_amount' => true,
        'fees' => false,
        'payout' => false,
        'confirmation_code' => true,
        'reservation_id' => true,
        'listing_id' => true,
        'listing_name' => true,
        'on_inactive_listing' => false,
        'collapsed_line_count' => true,
        'guest_name' => true,
        'nights' => true,
        'reservation_start_date' => true,
        'description' => true,
        'reference' => true,
        'unavailable_fields' => false,
        'synced_at' => true,
        'vrbo_listing_number' => true,
        'upcoming_status' => true,
        'platform' => true,
        'account' => true,
        'details' => false,
        'booking_payments_api' => true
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
        'transaction_id' => 'transactionId',
        'account_id' => 'accountId',
        'account_name' => 'accountName',
        'status' => 'status',
        'type' => 'type',
        'is_payout' => 'isPayout',
        'date' => 'date',
        'currency' => 'currency',
        'amount' => 'amount',
        'gross_amount' => 'grossAmount',
        'fees' => 'fees',
        'payout' => 'payout',
        'confirmation_code' => 'confirmationCode',
        'reservation_id' => 'reservationId',
        'listing_id' => 'listingId',
        'listing_name' => 'listingName',
        'on_inactive_listing' => 'onInactiveListing',
        'collapsed_line_count' => 'collapsedLineCount',
        'guest_name' => 'guestName',
        'nights' => 'nights',
        'reservation_start_date' => 'reservationStartDate',
        'description' => 'description',
        'reference' => 'reference',
        'unavailable_fields' => 'unavailableFields',
        'synced_at' => 'syncedAt',
        'vrbo_listing_number' => 'vrboListingNumber',
        'upcoming_status' => 'upcomingStatus',
        'platform' => 'platform',
        'account' => 'account',
        'details' => 'details',
        'booking_payments_api' => 'bookingPaymentsApi'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'transaction_id' => 'setTransactionId',
        'account_id' => 'setAccountId',
        'account_name' => 'setAccountName',
        'status' => 'setStatus',
        'type' => 'setType',
        'is_payout' => 'setIsPayout',
        'date' => 'setDate',
        'currency' => 'setCurrency',
        'amount' => 'setAmount',
        'gross_amount' => 'setGrossAmount',
        'fees' => 'setFees',
        'payout' => 'setPayout',
        'confirmation_code' => 'setConfirmationCode',
        'reservation_id' => 'setReservationId',
        'listing_id' => 'setListingId',
        'listing_name' => 'setListingName',
        'on_inactive_listing' => 'setOnInactiveListing',
        'collapsed_line_count' => 'setCollapsedLineCount',
        'guest_name' => 'setGuestName',
        'nights' => 'setNights',
        'reservation_start_date' => 'setReservationStartDate',
        'description' => 'setDescription',
        'reference' => 'setReference',
        'unavailable_fields' => 'setUnavailableFields',
        'synced_at' => 'setSyncedAt',
        'vrbo_listing_number' => 'setVrboListingNumber',
        'upcoming_status' => 'setUpcomingStatus',
        'platform' => 'setPlatform',
        'account' => 'setAccount',
        'details' => 'setDetails',
        'booking_payments_api' => 'setBookingPaymentsApi'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'transaction_id' => 'getTransactionId',
        'account_id' => 'getAccountId',
        'account_name' => 'getAccountName',
        'status' => 'getStatus',
        'type' => 'getType',
        'is_payout' => 'getIsPayout',
        'date' => 'getDate',
        'currency' => 'getCurrency',
        'amount' => 'getAmount',
        'gross_amount' => 'getGrossAmount',
        'fees' => 'getFees',
        'payout' => 'getPayout',
        'confirmation_code' => 'getConfirmationCode',
        'reservation_id' => 'getReservationId',
        'listing_id' => 'getListingId',
        'listing_name' => 'getListingName',
        'on_inactive_listing' => 'getOnInactiveListing',
        'collapsed_line_count' => 'getCollapsedLineCount',
        'guest_name' => 'getGuestName',
        'nights' => 'getNights',
        'reservation_start_date' => 'getReservationStartDate',
        'description' => 'getDescription',
        'reference' => 'getReference',
        'unavailable_fields' => 'getUnavailableFields',
        'synced_at' => 'getSyncedAt',
        'vrbo_listing_number' => 'getVrboListingNumber',
        'upcoming_status' => 'getUpcomingStatus',
        'platform' => 'getPlatform',
        'account' => 'getAccount',
        'details' => 'getDetails',
        'booking_payments_api' => 'getBookingPaymentsApi'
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
        $this->setIfExists('transaction_id', $data ?? [], null);
        $this->setIfExists('account_id', $data ?? [], null);
        $this->setIfExists('account_name', $data ?? [], null);
        $this->setIfExists('status', $data ?? [], null);
        $this->setIfExists('type', $data ?? [], null);
        $this->setIfExists('is_payout', $data ?? [], null);
        $this->setIfExists('date', $data ?? [], null);
        $this->setIfExists('currency', $data ?? [], null);
        $this->setIfExists('amount', $data ?? [], null);
        $this->setIfExists('gross_amount', $data ?? [], null);
        $this->setIfExists('fees', $data ?? [], null);
        $this->setIfExists('payout', $data ?? [], null);
        $this->setIfExists('confirmation_code', $data ?? [], null);
        $this->setIfExists('reservation_id', $data ?? [], null);
        $this->setIfExists('listing_id', $data ?? [], null);
        $this->setIfExists('listing_name', $data ?? [], null);
        $this->setIfExists('on_inactive_listing', $data ?? [], null);
        $this->setIfExists('collapsed_line_count', $data ?? [], null);
        $this->setIfExists('guest_name', $data ?? [], null);
        $this->setIfExists('nights', $data ?? [], null);
        $this->setIfExists('reservation_start_date', $data ?? [], null);
        $this->setIfExists('description', $data ?? [], null);
        $this->setIfExists('reference', $data ?? [], null);
        $this->setIfExists('unavailable_fields', $data ?? [], null);
        $this->setIfExists('synced_at', $data ?? [], null);
        $this->setIfExists('vrbo_listing_number', $data ?? [], null);
        $this->setIfExists('upcoming_status', $data ?? [], null);
        $this->setIfExists('platform', $data ?? [], null);
        $this->setIfExists('account', $data ?? [], null);
        $this->setIfExists('details', $data ?? [], null);
        $this->setIfExists('booking_payments_api', $data ?? [], null);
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

        if ($this->container['transaction_id'] === null && !$this->isNullableSetToNull('transaction_id')) {
            $invalidProperties[] = "'transaction_id' is required";
        }
        if ($this->container['status'] === null && !$this->isNullableSetToNull('status')) {
            $invalidProperties[] = "'status' is required";
        }
        if ($this->container['type'] === null && !$this->isNullableSetToNull('type')) {
            $invalidProperties[] = "'type' is required";
        }
        if ($this->container['is_payout'] === null) {
            $invalidProperties[] = "'is_payout' can't be null";
        }
        if ($this->container['fees'] === null) {
            $invalidProperties[] = "'fees' can't be null";
        }
        if ($this->container['payout'] === null) {
            $invalidProperties[] = "'payout' can't be null";
        }
        if ($this->container['on_inactive_listing'] === null) {
            $invalidProperties[] = "'on_inactive_listing' can't be null";
        }
        if ($this->container['unavailable_fields'] === null) {
            $invalidProperties[] = "'unavailable_fields' can't be null";
        }
        if ($this->container['platform'] === null && !$this->isNullableSetToNull('platform')) {
            $invalidProperties[] = "'platform' is required";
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
     * Gets transaction_id
     *
     * @return string|null
     */
    public function getTransactionId(): ?string
    {
        return $this->container['transaction_id'];
    }

    /**
     * Sets transaction_id
     *
     * @param string|null $transaction_id Stable id of the transaction. Upsert on it. Airbnb rows: `c<workspace>:<the line's Airbnb ledger id>` (the ledger id alone is `details.airbnb.transactionId`); Expedia rows: `expedia:<property id>:payment:<id>` / `…:invoice:<number>`.
     *
     * @return $this
     */
    public function setTransactionId(?string $transaction_id): static
    {
        if (is_null($transaction_id)) {
            array_push($this->openAPINullablesSetToNull, 'transaction_id');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('transaction_id', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['transaction_id'] = $transaction_id;

        return $this;
    }

    /**
     * Gets account_id
     *
     * @return string|null
     */
    public function getAccountId(): ?string
    {
        return $this->container['account_id'];
    }

    /**
     * Sets account_id
     *
     * @param string|null $account_id account_id
     *
     * @return $this
     */
    public function setAccountId(?string $account_id): static
    {
        if (is_null($account_id)) {
            array_push($this->openAPINullablesSetToNull, 'account_id');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('account_id', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['account_id'] = $account_id;

        return $this;
    }

    /**
     * Gets account_name
     *
     * @return string|null
     */
    public function getAccountName(): ?string
    {
        return $this->container['account_name'];
    }

    /**
     * Sets account_name
     *
     * @param string|null $account_name account_name
     *
     * @return $this
     */
    public function setAccountName(?string $account_name): static
    {
        if (is_null($account_name)) {
            array_push($this->openAPINullablesSetToNull, 'account_name');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('account_name', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['account_name'] = $account_name;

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
     * @param string|null $status Normalized settlement status: `COMPLETED` (paid out), `RELEASED` (Airbnb released it and has not paid it out yet — the payout is held or accumulating toward the next one; it becomes `COMPLETED` under its payout), `UPCOMING` (not released / scheduled). The stored value passes through when it maps to none.
     *
     * @return $this
     */
    public function setStatus(?string $status): static
    {
        if (is_null($status)) {
            array_push($this->openAPINullablesSetToNull, 'status');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('status', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['status'] = $status;

        return $this;
    }

    /**
     * Gets type
     *
     * @return string|null
     */
    public function getType(): ?string
    {
        return $this->container['type'];
    }

    /**
     * Sets type
     *
     * @param string|null $type Transaction type: `Payout`, `Reservation`, `Refund`, ….
     *
     * @return $this
     */
    public function setType(?string $type): static
    {
        if (is_null($type)) {
            array_push($this->openAPINullablesSetToNull, 'type');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('type', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['type'] = $type;

        return $this;
    }

    /**
     * Gets is_payout
     *
     * @return bool
     */
    public function getIsPayout(): bool
    {
        return $this->container['is_payout'];
    }

    /**
     * Sets is_payout
     *
     * @param bool $is_payout `true` when this is money that reached the host (a payout).
     *
     * @return $this
     */
    public function setIsPayout(bool $is_payout): static
    {
        if (is_null($is_payout)) {
            throw new InvalidArgumentException('non-nullable is_payout cannot be null');
        }
        $this->container['is_payout'] = $is_payout;

        return $this;
    }

    /**
     * Gets date
     *
     * @return string|null
     */
    public function getDate(): ?string
    {
        return $this->container['date'];
    }

    /**
     * Sets date
     *
     * @param string|null $date Transaction / payout date: `YYYY-MM-DD`, an ISO timestamp (Airbnb), or Booking.com's display form.
     *
     * @return $this
     */
    public function setDate(?string $date): static
    {
        if (is_null($date)) {
            array_push($this->openAPINullablesSetToNull, 'date');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('date', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['date'] = $date;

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
     * Gets amount
     *
     * @return float|null
     */
    public function getAmount(): ?float
    {
        return $this->container['amount'];
    }

    /**
     * Sets amount
     *
     * @param float|null $amount Net amount; for a payout, what the host received.
     *
     * @return $this
     */
    public function setAmount(?float $amount): static
    {
        if (is_null($amount)) {
            array_push($this->openAPINullablesSetToNull, 'amount');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('amount', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['amount'] = $amount;

        return $this;
    }

    /**
     * Gets gross_amount
     *
     * @return float|null
     */
    public function getGrossAmount(): ?float
    {
        return $this->container['gross_amount'];
    }

    /**
     * Sets gross_amount
     *
     * @param float|null $gross_amount Guest-paid gross (payouts).
     *
     * @return $this
     */
    public function setGrossAmount(?float $gross_amount): static
    {
        if (is_null($gross_amount)) {
            array_push($this->openAPINullablesSetToNull, 'gross_amount');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('gross_amount', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['gross_amount'] = $gross_amount;

        return $this;
    }

    /**
     * Gets fees
     *
     * @return \Repull\Model\TransactionFees
     */
    public function getFees(): \Repull\Model\TransactionFees
    {
        return $this->container['fees'];
    }

    /**
     * Sets fees
     *
     * @param \Repull\Model\TransactionFees $fees fees
     *
     * @return $this
     */
    public function setFees(\Repull\Model\TransactionFees $fees): static
    {
        if (is_null($fees)) {
            throw new InvalidArgumentException('non-nullable fees cannot be null');
        }
        $this->container['fees'] = $fees;

        return $this;
    }

    /**
     * Gets payout
     *
     * @return \Repull\Model\TransactionPayout
     */
    public function getPayout(): \Repull\Model\TransactionPayout
    {
        return $this->container['payout'];
    }

    /**
     * Sets payout
     *
     * @param \Repull\Model\TransactionPayout $payout payout
     *
     * @return $this
     */
    public function setPayout(\Repull\Model\TransactionPayout $payout): static
    {
        if (is_null($payout)) {
            throw new InvalidArgumentException('non-nullable payout cannot be null');
        }
        $this->container['payout'] = $payout;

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
     * Gets reservation_id
     *
     * @return string|null
     */
    public function getReservationId(): ?string
    {
        return $this->container['reservation_id'];
    }

    /**
     * Sets reservation_id
     *
     * @param string|null $reservation_id The Repull reservation id, when the reservation is in the workspace. A string, like every id in API responses.
     *
     * @return $this
     */
    public function setReservationId(?string $reservation_id): static
    {
        if (is_null($reservation_id)) {
            array_push($this->openAPINullablesSetToNull, 'reservation_id');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('reservation_id', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['reservation_id'] = $reservation_id;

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
     * @param string|null $listing_id The Repull listing id. A string, like every id in API responses. The channel's own listing id is in `details` (e.g. `details.airbnb.airbnbListingId`).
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
     * @param string|null $listing_name listing_name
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
     * Gets on_inactive_listing
     *
     * @return bool
     * @deprecated
     */
    public function getOnInactiveListing(): bool
    {
        return $this->container['on_inactive_listing'];
    }

    /**
     * Sets on_inactive_listing
     *
     * @param bool $on_inactive_listing Deprecated: always `false`. Rows on listings inactive in Repull (not billed) are never served, so no row is on one. Activate the listings to see their rows.
     *
     * @return $this
     * @deprecated
     */
    public function setOnInactiveListing(bool $on_inactive_listing): static
    {
        if (is_null($on_inactive_listing)) {
            throw new InvalidArgumentException('non-nullable on_inactive_listing cannot be null');
        }
        $this->container['on_inactive_listing'] = $on_inactive_listing;

        return $this;
    }

    /**
     * Gets collapsed_line_count
     *
     * @return int|null
     * @deprecated
     */
    public function getCollapsedLineCount(): ?int
    {
        return $this->container['collapsed_line_count'];
    }

    /**
     * Sets collapsed_line_count
     *
     * @param int|null $collapsed_line_count Deprecated: always `null`. Rows on inactive listings are no longer summed into one row.
     *
     * @return $this
     * @deprecated
     */
    public function setCollapsedLineCount(?int $collapsed_line_count): static
    {
        if (is_null($collapsed_line_count)) {
            array_push($this->openAPINullablesSetToNull, 'collapsed_line_count');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('collapsed_line_count', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['collapsed_line_count'] = $collapsed_line_count;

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
     * @param string|null $guest_name guest_name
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
     * Gets nights
     *
     * @return int|null
     */
    public function getNights(): ?int
    {
        return $this->container['nights'];
    }

    /**
     * Sets nights
     *
     * @param int|null $nights nights
     *
     * @return $this
     */
    public function setNights(?int $nights): static
    {
        if (is_null($nights)) {
            array_push($this->openAPINullablesSetToNull, 'nights');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('nights', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['nights'] = $nights;

        return $this;
    }

    /**
     * Gets reservation_start_date
     *
     * @return \DateTime|null
     */
    public function getReservationStartDate(): ?\DateTime
    {
        return $this->container['reservation_start_date'];
    }

    /**
     * Sets reservation_start_date
     *
     * @param \DateTime|null $reservation_start_date reservation_start_date
     *
     * @return $this
     */
    public function setReservationStartDate(?\DateTime $reservation_start_date): static
    {
        if (is_null($reservation_start_date)) {
            array_push($this->openAPINullablesSetToNull, 'reservation_start_date');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('reservation_start_date', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['reservation_start_date'] = $reservation_start_date;

        return $this;
    }

    /**
     * Gets description
     *
     * @return string|null
     */
    public function getDescription(): ?string
    {
        return $this->container['description'];
    }

    /**
     * Sets description
     *
     * @param string|null $description Airbnb's description: the stay dates, the resolution, or on a Payout row the payout method.
     *
     * @return $this
     */
    public function setDescription(?string $description): static
    {
        if (is_null($description)) {
            array_push($this->openAPINullablesSetToNull, 'description');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('description', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['description'] = $description;

        return $this;
    }

    /**
     * Gets reference
     *
     * @return string|null
     */
    public function getReference(): ?string
    {
        return $this->container['reference'];
    }

    /**
     * Sets reference
     *
     * @param string|null $reference The resolution id on resolution payouts and adjustments; else `null`.
     *
     * @return $this
     */
    public function setReference(?string $reference): static
    {
        if (is_null($reference)) {
            array_push($this->openAPINullablesSetToNull, 'reference');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('reference', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['reference'] = $reference;

        return $this;
    }

    /**
     * Gets unavailable_fields
     *
     * @return string[]
     */
    public function getUnavailableFields(): array
    {
        return $this->container['unavailable_fields'];
    }

    /**
     * Sets unavailable_fields
     *
     * @param string[] $unavailable_fields unavailable_fields
     *
     * @return $this
     */
    public function setUnavailableFields(array $unavailable_fields): static
    {
        if (is_null($unavailable_fields)) {
            throw new InvalidArgumentException('non-nullable unavailable_fields cannot be null');
        }
        $this->container['unavailable_fields'] = $unavailable_fields;

        return $this;
    }

    /**
     * Gets synced_at
     *
     * @return \DateTime|null
     */
    public function getSyncedAt(): ?\DateTime
    {
        return $this->container['synced_at'];
    }

    /**
     * Sets synced_at
     *
     * @param \DateTime|null $synced_at synced_at
     *
     * @return $this
     */
    public function setSyncedAt(?\DateTime $synced_at): static
    {
        if (is_null($synced_at)) {
            array_push($this->openAPINullablesSetToNull, 'synced_at');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('synced_at', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['synced_at'] = $synced_at;

        return $this;
    }

    /**
     * Gets vrbo_listing_number
     *
     * @return string|null
     */
    public function getVrboListingNumber(): ?string
    {
        return $this->container['vrbo_listing_number'];
    }

    /**
     * Sets vrbo_listing_number
     *
     * @param string|null $vrbo_listing_number vrbo_listing_number
     *
     * @return $this
     */
    public function setVrboListingNumber(?string $vrbo_listing_number): static
    {
        if (is_null($vrbo_listing_number)) {
            array_push($this->openAPINullablesSetToNull, 'vrbo_listing_number');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('vrbo_listing_number', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['vrbo_listing_number'] = $vrbo_listing_number;

        return $this;
    }

    /**
     * Gets upcoming_status
     *
     * @return string|null
     */
    public function getUpcomingStatus(): ?string
    {
        return $this->container['upcoming_status'];
    }

    /**
     * Sets upcoming_status
     *
     * @param string|null $upcoming_status On an UPCOMING line: Vrbo's status for the payout (`Scheduled`, `Blocked`, …).
     *
     * @return $this
     */
    public function setUpcomingStatus(?string $upcoming_status): static
    {
        if (is_null($upcoming_status)) {
            array_push($this->openAPINullablesSetToNull, 'upcoming_status');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('upcoming_status', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['upcoming_status'] = $upcoming_status;

        return $this;
    }

    /**
     * Gets platform
     *
     * @return string|null
     */
    public function getPlatform(): ?string
    {
        return $this->container['platform'];
    }

    /**
     * Sets platform
     *
     * @param string|null $platform Normalized channel: `airbnb`, `booking` (Booking.com, however connected — never `booking_extranet`), `vrbo` or `expedia` (other sources, such as website payments, pass through as stored).
     *
     * @return $this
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
        $this->container['platform'] = $platform;

        return $this;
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
     * @param \Repull\Model\RecordAccount|null $account The connected account this row belongs to — the same block as on reservations and webhooks (Airbnb: the host; Booking.com: the hotel's account; Vrbo: the sign-in; Expedia: the Partner Central login, `hotelId` the property). Filter on it with `?account=`. Null when it cannot be resolved.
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
     * Gets details
     *
     * @return \Repull\Model\TransactionDetails|null
     */
    public function getDetails(): ?\Repull\Model\TransactionDetails
    {
        return $this->container['details'];
    }

    /**
     * Sets details
     *
     * @param \Repull\Model\TransactionDetails|null $details The channel's own fields (always on `GET /v1/transactions`; not on the deprecated per-channel endpoints).
     *
     * @return $this
     */
    public function setDetails(?\Repull\Model\TransactionDetails $details): static
    {
        if (is_null($details)) {
            throw new InvalidArgumentException('non-nullable details cannot be null');
        }
        $this->container['details'] = $details;

        return $this;
    }

    /**
     * Gets booking_payments_api
     *
     * @return \Repull\Model\TransactionBookingPaymentsApi|null
     */
    public function getBookingPaymentsApi(): ?\Repull\Model\TransactionBookingPaymentsApi
    {
        return $this->container['booking_payments_api'];
    }

    /**
     * Sets booking_payments_api
     *
     * @param \Repull\Model\TransactionBookingPaymentsApi|null $booking_payments_api booking_payments_api
     *
     * @return $this
     */
    public function setBookingPaymentsApi(?\Repull\Model\TransactionBookingPaymentsApi $booking_payments_api): static
    {
        if (is_null($booking_payments_api)) {
            array_push($this->openAPINullablesSetToNull, 'booking_payments_api');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('booking_payments_api', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['booking_payments_api'] = $booking_payments_api;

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


