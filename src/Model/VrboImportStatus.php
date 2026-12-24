<?php
/**
 * VrboImportStatus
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
 * VrboImportStatus Class Doc Comment
 *
 * @description Where a Vrbo account import stands. Nothing is imported until its unit mapping is confirmed; then upcoming bookings and the last 30 days of messages come first, and the whole account history after.
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class VrboImportStatus implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'VrboImportStatus';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'account_id' => 'int',
        'state' => 'string',
        'access_type' => 'string',
        'requested_at' => '\DateTime',
        'priority_imported_at' => '\DateTime',
        'history_completed_at' => '\DateTime',
        'history_complete' => 'bool',
        'last_synced_at' => '\DateTime',
        'conversations_seen' => 'int',
        'conversations_imported' => 'int',
        'reservations' => 'int'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'account_id' => null,
        'state' => null,
        'access_type' => null,
        'requested_at' => 'date-time',
        'priority_imported_at' => 'date-time',
        'history_completed_at' => 'date-time',
        'history_complete' => null,
        'last_synced_at' => 'date-time',
        'conversations_seen' => null,
        'conversations_imported' => null,
        'reservations' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'account_id' => false,
        'state' => false,
        'access_type' => true,
        'requested_at' => true,
        'priority_imported_at' => true,
        'history_completed_at' => true,
        'history_complete' => false,
        'last_synced_at' => true,
        'conversations_seen' => false,
        'conversations_imported' => false,
        'reservations' => false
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
        'account_id' => 'accountId',
        'state' => 'state',
        'access_type' => 'accessType',
        'requested_at' => 'requestedAt',
        'priority_imported_at' => 'priorityImportedAt',
        'history_completed_at' => 'historyCompletedAt',
        'history_complete' => 'historyComplete',
        'last_synced_at' => 'lastSyncedAt',
        'conversations_seen' => 'conversationsSeen',
        'conversations_imported' => 'conversationsImported',
        'reservations' => 'reservations'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'account_id' => 'setAccountId',
        'state' => 'setState',
        'access_type' => 'setAccessType',
        'requested_at' => 'setRequestedAt',
        'priority_imported_at' => 'setPriorityImportedAt',
        'history_completed_at' => 'setHistoryCompletedAt',
        'history_complete' => 'setHistoryComplete',
        'last_synced_at' => 'setLastSyncedAt',
        'conversations_seen' => 'setConversationsSeen',
        'conversations_imported' => 'setConversationsImported',
        'reservations' => 'setReservations'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'account_id' => 'getAccountId',
        'state' => 'getState',
        'access_type' => 'getAccessType',
        'requested_at' => 'getRequestedAt',
        'priority_imported_at' => 'getPriorityImportedAt',
        'history_completed_at' => 'getHistoryCompletedAt',
        'history_complete' => 'getHistoryComplete',
        'last_synced_at' => 'getLastSyncedAt',
        'conversations_seen' => 'getConversationsSeen',
        'conversations_imported' => 'getConversationsImported',
        'reservations' => 'getReservations'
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

    public const STATE_NOT_STARTED = 'not_started';
    public const STATE_IMPORTING = 'importing';
    public const STATE_IMPORTING_HISTORY = 'importing_history';
    public const STATE_IMPORTED = 'imported';
    public const ACCESS_TYPE_MESSAGING = 'messaging';
    public const ACCESS_TYPE_FULL_ACCESS = 'full_access';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getStateAllowableValues()
    {
        return [
            self::STATE_NOT_STARTED,
            self::STATE_IMPORTING,
            self::STATE_IMPORTING_HISTORY,
            self::STATE_IMPORTED,
        ];
    }

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getAccessTypeAllowableValues()
    {
        return [
            self::ACCESS_TYPE_MESSAGING,
            self::ACCESS_TYPE_FULL_ACCESS,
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
        $this->setIfExists('account_id', $data ?? [], null);
        $this->setIfExists('state', $data ?? [], null);
        $this->setIfExists('access_type', $data ?? [], null);
        $this->setIfExists('requested_at', $data ?? [], null);
        $this->setIfExists('priority_imported_at', $data ?? [], null);
        $this->setIfExists('history_completed_at', $data ?? [], null);
        $this->setIfExists('history_complete', $data ?? [], null);
        $this->setIfExists('last_synced_at', $data ?? [], null);
        $this->setIfExists('conversations_seen', $data ?? [], null);
        $this->setIfExists('conversations_imported', $data ?? [], null);
        $this->setIfExists('reservations', $data ?? [], null);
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

        $allowedValues = self::getStateAllowableValues();
        if (!is_null($this->container['state']) && !in_array($this->container['state'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'state', must be one of '%s'",
                $this->container['state'],
                implode("', '", $allowedValues)
            );
        }

        $allowedValues = self::getAccessTypeAllowableValues();
        if (!is_null($this->container['access_type']) && !in_array($this->container['access_type'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'access_type', must be one of '%s'",
                $this->container['access_type'],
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
     * Gets account_id
     *
     * @return int|null
     */
    public function getAccountId(): ?int
    {
        return $this->container['account_id'];
    }

    /**
     * Sets account_id
     *
     * @param int|null $account_id account_id
     *
     * @return $this
     */
    public function setAccountId(?int $account_id): static
    {
        if (is_null($account_id)) {
            throw new InvalidArgumentException('non-nullable account_id cannot be null');
        }
        $this->container['account_id'] = $account_id;

        return $this;
    }

    /**
     * Gets state
     *
     * @return string|null
     */
    public function getState(): ?string
    {
        return $this->container['state'];
    }

    /**
     * Sets state
     *
     * @param string|null $state state
     *
     * @return $this
     */
    public function setState(?string $state): static
    {
        if (is_null($state)) {
            throw new InvalidArgumentException('non-nullable state cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['state'] = $state;

        return $this;
    }

    /**
     * Gets access_type
     *
     * @return string|null
     */
    public function getAccessType(): ?string
    {
        return $this->container['access_type'];
    }

    /**
     * Sets access_type
     *
     * @param string|null $access_type `messaging`: bookings and messages only, the calendar is never pushed.
     *
     * @return $this
     */
    public function setAccessType(?string $access_type): static
    {
        if (is_null($access_type)) {
            array_push($this->openAPINullablesSetToNull, 'access_type');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('access_type', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['access_type'] = $access_type;

        return $this;
    }

    /**
     * Gets requested_at
     *
     * @return \DateTime|null
     */
    public function getRequestedAt(): ?\DateTime
    {
        return $this->container['requested_at'];
    }

    /**
     * Sets requested_at
     *
     * @param \DateTime|null $requested_at When the mapping was confirmed.
     *
     * @return $this
     */
    public function setRequestedAt(?\DateTime $requested_at): static
    {
        if (is_null($requested_at)) {
            array_push($this->openAPINullablesSetToNull, 'requested_at');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('requested_at', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['requested_at'] = $requested_at;

        return $this;
    }

    /**
     * Gets priority_imported_at
     *
     * @return \DateTime|null
     */
    public function getPriorityImportedAt(): ?\DateTime
    {
        return $this->container['priority_imported_at'];
    }

    /**
     * Sets priority_imported_at
     *
     * @param \DateTime|null $priority_imported_at Upcoming bookings and the last 30 days are in.
     *
     * @return $this
     */
    public function setPriorityImportedAt(?\DateTime $priority_imported_at): static
    {
        if (is_null($priority_imported_at)) {
            array_push($this->openAPINullablesSetToNull, 'priority_imported_at');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('priority_imported_at', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['priority_imported_at'] = $priority_imported_at;

        return $this;
    }

    /**
     * Gets history_completed_at
     *
     * @return \DateTime|null
     */
    public function getHistoryCompletedAt(): ?\DateTime
    {
        return $this->container['history_completed_at'];
    }

    /**
     * Sets history_completed_at
     *
     * @param \DateTime|null $history_completed_at history_completed_at
     *
     * @return $this
     */
    public function setHistoryCompletedAt(?\DateTime $history_completed_at): static
    {
        if (is_null($history_completed_at)) {
            array_push($this->openAPINullablesSetToNull, 'history_completed_at');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('history_completed_at', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['history_completed_at'] = $history_completed_at;

        return $this;
    }

    /**
     * Gets history_complete
     *
     * @return bool|null
     */
    public function getHistoryComplete(): ?bool
    {
        return $this->container['history_complete'];
    }

    /**
     * Sets history_complete
     *
     * @param bool|null $history_complete The whole account history is imported.
     *
     * @return $this
     */
    public function setHistoryComplete(?bool $history_complete): static
    {
        if (is_null($history_complete)) {
            throw new InvalidArgumentException('non-nullable history_complete cannot be null');
        }
        $this->container['history_complete'] = $history_complete;

        return $this;
    }

    /**
     * Gets last_synced_at
     *
     * @return \DateTime|null
     */
    public function getLastSyncedAt(): ?\DateTime
    {
        return $this->container['last_synced_at'];
    }

    /**
     * Sets last_synced_at
     *
     * @param \DateTime|null $last_synced_at Last completed sync (Vrbo is read every few minutes and on each Vrbo notification email).
     *
     * @return $this
     */
    public function setLastSyncedAt(?\DateTime $last_synced_at): static
    {
        if (is_null($last_synced_at)) {
            array_push($this->openAPINullablesSetToNull, 'last_synced_at');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('last_synced_at', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['last_synced_at'] = $last_synced_at;

        return $this;
    }

    /**
     * Gets conversations_seen
     *
     * @return int|null
     */
    public function getConversationsSeen(): ?int
    {
        return $this->container['conversations_seen'];
    }

    /**
     * Sets conversations_seen
     *
     * @param int|null $conversations_seen conversations_seen
     *
     * @return $this
     */
    public function setConversationsSeen(?int $conversations_seen): static
    {
        if (is_null($conversations_seen)) {
            throw new InvalidArgumentException('non-nullable conversations_seen cannot be null');
        }
        $this->container['conversations_seen'] = $conversations_seen;

        return $this;
    }

    /**
     * Gets conversations_imported
     *
     * @return int|null
     */
    public function getConversationsImported(): ?int
    {
        return $this->container['conversations_imported'];
    }

    /**
     * Sets conversations_imported
     *
     * @param int|null $conversations_imported conversations_imported
     *
     * @return $this
     */
    public function setConversationsImported(?int $conversations_imported): static
    {
        if (is_null($conversations_imported)) {
            throw new InvalidArgumentException('non-nullable conversations_imported cannot be null');
        }
        $this->container['conversations_imported'] = $conversations_imported;

        return $this;
    }

    /**
     * Gets reservations
     *
     * @return int|null
     */
    public function getReservations(): ?int
    {
        return $this->container['reservations'];
    }

    /**
     * Sets reservations
     *
     * @param int|null $reservations Bookings imported so far.
     *
     * @return $this
     */
    public function setReservations(?int $reservations): static
    {
        if (is_null($reservations)) {
            throw new InvalidArgumentException('non-nullable reservations cannot be null');
        }
        $this->container['reservations'] = $reservations;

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


