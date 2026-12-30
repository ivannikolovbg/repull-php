<?php
/**
 * WebhookEvent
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
 * WebhookEvent Class Doc Comment
 *
 * @description The full event envelope POSTed to your webhook URL. Discriminated on &#x60;type&#x60; — narrow &#x60;event.data&#x60; by switching on &#x60;event.type&#x60;. Use the matching &#x60;*Event&#x60; variant directly if your SDK lacks discriminator support. Events about an inactive listing (reservations, messages, alterations, reviews, payments, calendar and listing events) are not delivered. The data keeps syncing while the listing is inactive, but its events are never sent — including after you reactivate it; webhooks resume for events that happen from reactivation on. Account-level events are always delivered.
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class WebhookEvent implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = 'event';

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'WebhookEvent';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'event' => 'string',
        'event_id' => 'string',
        'api_version' => 'string',
        'timestamp' => '\DateTime',
        'account' => '\Repull\Model\WebhookEventAccount',
        'workspace_id' => 'int',
        'data' => '\Repull\Model\MigrationImportPayload'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'event' => null,
        'event_id' => 'uuid',
        'api_version' => null,
        'timestamp' => 'date-time',
        'account' => null,
        'workspace_id' => null,
        'data' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'event' => false,
        'event_id' => false,
        'api_version' => false,
        'timestamp' => false,
        'account' => true,
        'workspace_id' => false,
        'data' => false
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
        'event' => 'event',
        'event_id' => 'eventId',
        'api_version' => 'apiVersion',
        'timestamp' => 'timestamp',
        'account' => 'account',
        'workspace_id' => 'workspaceId',
        'data' => 'data'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'event' => 'setEvent',
        'event_id' => 'setEventId',
        'api_version' => 'setApiVersion',
        'timestamp' => 'setTimestamp',
        'account' => 'setAccount',
        'workspace_id' => 'setWorkspaceId',
        'data' => 'setData'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'event' => 'getEvent',
        'event_id' => 'getEventId',
        'api_version' => 'getApiVersion',
        'timestamp' => 'getTimestamp',
        'account' => 'getAccount',
        'workspace_id' => 'getWorkspaceId',
        'data' => 'getData'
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

    public const EVENT_ACCOUNT_CALENDAR_ACCESS_CHANGED = 'account.calendar_access_changed';
    public const EVENT_ACCOUNT_CARD_VAULT_RESUMED = 'account.card_vault.resumed';
    public const EVENT_ACCOUNT_CARD_VAULT_SUSPENDED = 'account.card_vault.suspended';
    public const EVENT_ACCOUNT_CREATED = 'account.created';
    public const EVENT_ACCOUNT_DISCONNECTED = 'account.disconnected';
    public const EVENT_ACCOUNT_IMPORT_COMPLETED = 'account.import.completed';
    public const EVENT_ACCOUNT_IMPORT_FAILED = 'account.import.failed';
    public const EVENT_ACCOUNT_IMPORT_STARTED = 'account.import.started';
    public const EVENT_ACCOUNT_NOTIFICATIONS_MISSING = 'account.notifications_missing';
    public const EVENT_ACCOUNT_UNITS_ADDED = 'account.units.added';
    public const EVENT_AI_OPERATION_COMPLETED = 'ai.operation.completed';
    public const EVENT_AI_OPERATION_FAILED = 'ai.operation.failed';
    public const EVENT_AIRBNB_OPTIMIZE_OPPORTUNITIES_REFRESHED = 'airbnb.optimize.opportunities_refreshed';
    public const EVENT_AIRBNB_OPTIMIZE_WINDOW_ENDED = 'airbnb.optimize.window_ended';
    public const EVENT_AIRBNB_OPTIMIZE_WINDOW_STARTED = 'airbnb.optimize.window_started';
    public const EVENT_AIRBNB_SEAMLESS_ENTRY_DISCONNECTED = 'airbnb.seamless_entry.disconnected';
    public const EVENT_BOOKING_UNACKNOWLEDGED = 'booking.unacknowledged';
    public const EVENT_CHANNEL_DEGRADED = 'channel.degraded';
    public const EVENT_CHANNEL_SYNC_FAILED = 'channel.sync.failed';
    public const EVENT_CONNECT_SESSION_ABANDONED = 'connect.session.abandoned';
    public const EVENT_CONNECT_SESSION_COMPLETED = 'connect.session.completed';
    public const EVENT_CONVERSATION_MESSAGE_STATUS_CHANGED = 'conversation.message.status_changed';
    public const EVENT_INQUIRY_CREATED = 'inquiry.created';
    public const EVENT_INQUIRY_UPDATED = 'inquiry.updated';
    public const EVENT_LISTING_CONTENT_REVIEW_STATUS_CHANGED = 'listing.content_review.status_changed';
    public const EVENT_LISTING_CONTRACT_STATUS_CHANGED = 'listing.contract.status_changed';
    public const EVENT_LISTING_CREATED = 'listing.created';
    public const EVENT_LISTING_DELETED = 'listing.deleted';
    public const EVENT_LISTING_ICAL_FEED_CHANGED = 'listing.ical_feed_changed';
    public const EVENT_LISTING_REACTIVATED = 'listing.reactivated';
    public const EVENT_LISTING_SUSPENDED = 'listing.suspended';
    public const EVENT_LISTING_UPDATED = 'listing.updated';
    public const EVENT_MIGRATION_COMPLETED = 'migration.completed';
    public const EVENT_MIGRATION_FAILED = 'migration.failed';
    public const EVENT_PAYMENT_COMPLETED = 'payment.completed';
    public const EVENT_PAYMENT_REFUNDED = 'payment.refunded';
    public const EVENT_PAYOUT_COMPLETED = 'payout.completed';
    public const EVENT_REPULL_PING = 'repull.ping';
    public const EVENT_RESERVATION_ALTERATION_CREATED = 'reservation.alteration.created';
    public const EVENT_RESERVATION_ALTERATION_RESPONDED = 'reservation.alteration.responded';
    public const EVENT_RESERVATION_CANCELLED = 'reservation.cancelled';
    public const EVENT_RESERVATION_CARD_DELETED = 'reservation.card.deleted';
    public const EVENT_RESERVATION_CARD_STATUS_CHANGED = 'reservation.card.status_changed';
    public const EVENT_RESERVATION_CARD_TOKENIZED = 'reservation.card.tokenized';
    public const EVENT_RESERVATION_CREATED = 'reservation.created';
    public const EVENT_RESERVATION_MESSAGE_REACTION = 'reservation.message.reaction';
    public const EVENT_RESERVATION_MESSAGE_READ = 'reservation.message.read';
    public const EVENT_RESERVATION_MESSAGE_RECEIVED = 'reservation.message.received';
    public const EVENT_RESERVATION_MESSAGE_SENT = 'reservation.message.sent';
    public const EVENT_RESERVATION_MESSAGE_UPDATED = 'reservation.message.updated';
    public const EVENT_RESERVATION_REQUEST_CREATED = 'reservation.request.created';
    public const EVENT_RESERVATION_REQUEST_UPDATED = 'reservation.request.updated';
    public const EVENT_RESERVATION_THREAD_ASSIGNED = 'reservation.thread.assigned';
    public const EVENT_RESERVATION_UPDATED = 'reservation.updated';
    public const EVENT_REVIEW_CREATED = 'review.created';
    public const EVENT_REVIEW_RESPONDED = 'review.responded';
    public const EVENT_USAGE_QUOTA_WARNING = 'usage.quota.warning';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getEventAllowableValues()
    {
        return [
            self::EVENT_ACCOUNT_CALENDAR_ACCESS_CHANGED,
            self::EVENT_ACCOUNT_CARD_VAULT_RESUMED,
            self::EVENT_ACCOUNT_CARD_VAULT_SUSPENDED,
            self::EVENT_ACCOUNT_CREATED,
            self::EVENT_ACCOUNT_DISCONNECTED,
            self::EVENT_ACCOUNT_IMPORT_COMPLETED,
            self::EVENT_ACCOUNT_IMPORT_FAILED,
            self::EVENT_ACCOUNT_IMPORT_STARTED,
            self::EVENT_ACCOUNT_NOTIFICATIONS_MISSING,
            self::EVENT_ACCOUNT_UNITS_ADDED,
            self::EVENT_AI_OPERATION_COMPLETED,
            self::EVENT_AI_OPERATION_FAILED,
            self::EVENT_AIRBNB_OPTIMIZE_OPPORTUNITIES_REFRESHED,
            self::EVENT_AIRBNB_OPTIMIZE_WINDOW_ENDED,
            self::EVENT_AIRBNB_OPTIMIZE_WINDOW_STARTED,
            self::EVENT_AIRBNB_SEAMLESS_ENTRY_DISCONNECTED,
            self::EVENT_BOOKING_UNACKNOWLEDGED,
            self::EVENT_CHANNEL_DEGRADED,
            self::EVENT_CHANNEL_SYNC_FAILED,
            self::EVENT_CONNECT_SESSION_ABANDONED,
            self::EVENT_CONNECT_SESSION_COMPLETED,
            self::EVENT_CONVERSATION_MESSAGE_STATUS_CHANGED,
            self::EVENT_INQUIRY_CREATED,
            self::EVENT_INQUIRY_UPDATED,
            self::EVENT_LISTING_CONTENT_REVIEW_STATUS_CHANGED,
            self::EVENT_LISTING_CONTRACT_STATUS_CHANGED,
            self::EVENT_LISTING_CREATED,
            self::EVENT_LISTING_DELETED,
            self::EVENT_LISTING_ICAL_FEED_CHANGED,
            self::EVENT_LISTING_REACTIVATED,
            self::EVENT_LISTING_SUSPENDED,
            self::EVENT_LISTING_UPDATED,
            self::EVENT_MIGRATION_COMPLETED,
            self::EVENT_MIGRATION_FAILED,
            self::EVENT_PAYMENT_COMPLETED,
            self::EVENT_PAYMENT_REFUNDED,
            self::EVENT_PAYOUT_COMPLETED,
            self::EVENT_REPULL_PING,
            self::EVENT_RESERVATION_ALTERATION_CREATED,
            self::EVENT_RESERVATION_ALTERATION_RESPONDED,
            self::EVENT_RESERVATION_CANCELLED,
            self::EVENT_RESERVATION_CARD_DELETED,
            self::EVENT_RESERVATION_CARD_STATUS_CHANGED,
            self::EVENT_RESERVATION_CARD_TOKENIZED,
            self::EVENT_RESERVATION_CREATED,
            self::EVENT_RESERVATION_MESSAGE_REACTION,
            self::EVENT_RESERVATION_MESSAGE_READ,
            self::EVENT_RESERVATION_MESSAGE_RECEIVED,
            self::EVENT_RESERVATION_MESSAGE_SENT,
            self::EVENT_RESERVATION_MESSAGE_UPDATED,
            self::EVENT_RESERVATION_REQUEST_CREATED,
            self::EVENT_RESERVATION_REQUEST_UPDATED,
            self::EVENT_RESERVATION_THREAD_ASSIGNED,
            self::EVENT_RESERVATION_UPDATED,
            self::EVENT_REVIEW_CREATED,
            self::EVENT_REVIEW_RESPONDED,
            self::EVENT_USAGE_QUOTA_WARNING,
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
        // Initialize discriminator property with the model name.
        $this->container['event'] = static::$openAPIModelName;

        $this->setIfExists('event', $data ?? [], null);
        $this->setIfExists('event_id', $data ?? [], null);
        $this->setIfExists('api_version', $data ?? [], null);
        $this->setIfExists('timestamp', $data ?? [], null);
        $this->setIfExists('account', $data ?? [], null);
        $this->setIfExists('workspace_id', $data ?? [], null);
        $this->setIfExists('data', $data ?? [], null);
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

        if ($this->container['event'] === null) {
            $invalidProperties[] = "'event' can't be null";
        }
        $allowedValues = self::getEventAllowableValues();
        if (!is_null($this->container['event']) && !in_array($this->container['event'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'event', must be one of '%s'",
                $this->container['event'],
                implode("', '", $allowedValues)
            );
        }

        if ($this->container['event_id'] === null) {
            $invalidProperties[] = "'event_id' can't be null";
        }
        if ($this->container['api_version'] === null) {
            $invalidProperties[] = "'api_version' can't be null";
        }
        if ($this->container['timestamp'] === null) {
            $invalidProperties[] = "'timestamp' can't be null";
        }
        if ($this->container['workspace_id'] === null) {
            $invalidProperties[] = "'workspace_id' can't be null";
        }
        if ($this->container['data'] === null) {
            $invalidProperties[] = "'data' can't be null";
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
     * Gets event
     *
     * @return string
     */
    public function getEvent(): string
    {
        return $this->container['event'];
    }

    /**
     * Sets event
     *
     * @param string $event The event name. This field is `event`, not `type`.
     *
     * @return $this
     */
    public function setEvent(string $event): static
    {
        if (is_null($event)) {
            throw new InvalidArgumentException('non-nullable event cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['event'] = $event;

        return $this;
    }

    /**
     * Gets event_id
     *
     * @return string
     */
    public function getEventId(): string
    {
        return $this->container['event_id'];
    }

    /**
     * Sets event_id
     *
     * @param string $event_id Stable across every delivery and replay of this logical event — dedupe on it.
     *
     * @return $this
     */
    public function setEventId(string $event_id): static
    {
        if (is_null($event_id)) {
            throw new InvalidArgumentException('non-nullable event_id cannot be null');
        }
        $this->container['event_id'] = $event_id;

        return $this;
    }

    /**
     * Gets api_version
     *
     * @return string
     */
    public function getApiVersion(): string
    {
        return $this->container['api_version'];
    }

    /**
     * Sets api_version
     *
     * @param string $api_version api_version
     *
     * @return $this
     */
    public function setApiVersion(string $api_version): static
    {
        if (is_null($api_version)) {
            throw new InvalidArgumentException('non-nullable api_version cannot be null');
        }
        $this->container['api_version'] = $api_version;

        return $this;
    }

    /**
     * Gets timestamp
     *
     * @return \DateTime
     */
    public function getTimestamp(): \DateTime
    {
        return $this->container['timestamp'];
    }

    /**
     * Sets timestamp
     *
     * @param \DateTime $timestamp When this delivery was built.
     *
     * @return $this
     */
    public function setTimestamp(\DateTime $timestamp): static
    {
        if (is_null($timestamp)) {
            throw new InvalidArgumentException('non-nullable timestamp cannot be null');
        }
        $this->container['timestamp'] = $timestamp;

        return $this;
    }

    /**
     * Gets account
     *
     * @return \Repull\Model\WebhookEventAccount|null
     */
    public function getAccount(): ?\Repull\Model\WebhookEventAccount
    {
        return $this->container['account'];
    }

    /**
     * Sets account
     *
     * @param \Repull\Model\WebhookEventAccount|null $account account
     *
     * @return $this
     */
    public function setAccount(?\Repull\Model\WebhookEventAccount $account): static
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
     * Gets workspace_id
     *
     * @return int
     */
    public function getWorkspaceId(): int
    {
        return $this->container['workspace_id'];
    }

    /**
     * Sets workspace_id
     *
     * @param int $workspace_id The migration's workspace — pass it as `X-Workspace-Id`, or to `GET /v1/migrations/{workspaceId}`. Always present on migration events. A JSON number here; `POST /v1/connect` and `GET /v1/workspaces` return the same id as a string, so compare as strings.
     *
     * @return $this
     */
    public function setWorkspaceId(int $workspace_id): static
    {
        if (is_null($workspace_id)) {
            throw new InvalidArgumentException('non-nullable workspace_id cannot be null');
        }
        $this->container['workspace_id'] = $workspace_id;

        return $this;
    }

    /**
     * Gets data
     *
     * @return \Repull\Model\MigrationImportPayload
     */
    public function getData(): \Repull\Model\MigrationImportPayload
    {
        return $this->container['data'];
    }

    /**
     * Sets data
     *
     * @param \Repull\Model\MigrationImportPayload $data data
     *
     * @return $this
     */
    public function setData(\Repull\Model\MigrationImportPayload $data): static
    {
        if (is_null($data)) {
            throw new InvalidArgumentException('non-nullable data cannot be null');
        }
        $this->container['data'] = $data;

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


