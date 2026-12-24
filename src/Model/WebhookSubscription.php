<?php
/**
 * WebhookSubscription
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
 * WebhookSubscription Class Doc Comment
 *
 * @description A registered webhook endpoint. The &#x60;secret&#x60; field is only present in the response of &#x60;POST /v1/webhooks&#x60; and &#x60;POST /v1/webhooks/{id}/rotate-secret&#x60; (Stripe pattern — capture it then; it is masked everywhere else).
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class WebhookSubscription implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'WebhookSubscription';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'id' => 'string',
        'url' => 'string',
        'description' => 'string',
        'events' => '\Repull\Model\WebhookEventType[]',
        'workspace_scope' => 'string',
        'workspace_ids' => 'string[]',
        'api_version' => 'string',
        'status' => 'string',
        'consecutive_failures' => 'int',
        'last_delivered_at' => '\DateTime',
        'last_success_at' => '\DateTime',
        'last_failure_at' => '\DateTime',
        'last_delivery_status' => 'int',
        'disabled_at' => '\DateTime',
        'created_at' => '\DateTime',
        'updated_at' => '\DateTime',
        'secret_masked' => 'string',
        'secret' => 'string'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'id' => 'uuid',
        'url' => 'uri',
        'description' => null,
        'events' => null,
        'workspace_scope' => null,
        'workspace_ids' => null,
        'api_version' => null,
        'status' => null,
        'consecutive_failures' => null,
        'last_delivered_at' => 'date-time',
        'last_success_at' => 'date-time',
        'last_failure_at' => 'date-time',
        'last_delivery_status' => null,
        'disabled_at' => 'date-time',
        'created_at' => 'date-time',
        'updated_at' => 'date-time',
        'secret_masked' => null,
        'secret' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'id' => false,
        'url' => false,
        'description' => true,
        'events' => false,
        'workspace_scope' => false,
        'workspace_ids' => true,
        'api_version' => false,
        'status' => false,
        'consecutive_failures' => false,
        'last_delivered_at' => true,
        'last_success_at' => true,
        'last_failure_at' => true,
        'last_delivery_status' => true,
        'disabled_at' => true,
        'created_at' => false,
        'updated_at' => false,
        'secret_masked' => true,
        'secret' => true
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
        'url' => 'url',
        'description' => 'description',
        'events' => 'events',
        'workspace_scope' => 'workspaceScope',
        'workspace_ids' => 'workspaceIds',
        'api_version' => 'apiVersion',
        'status' => 'status',
        'consecutive_failures' => 'consecutiveFailures',
        'last_delivered_at' => 'lastDeliveredAt',
        'last_success_at' => 'lastSuccessAt',
        'last_failure_at' => 'lastFailureAt',
        'last_delivery_status' => 'lastDeliveryStatus',
        'disabled_at' => 'disabledAt',
        'created_at' => 'createdAt',
        'updated_at' => 'updatedAt',
        'secret_masked' => 'secretMasked',
        'secret' => 'secret'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'id' => 'setId',
        'url' => 'setUrl',
        'description' => 'setDescription',
        'events' => 'setEvents',
        'workspace_scope' => 'setWorkspaceScope',
        'workspace_ids' => 'setWorkspaceIds',
        'api_version' => 'setApiVersion',
        'status' => 'setStatus',
        'consecutive_failures' => 'setConsecutiveFailures',
        'last_delivered_at' => 'setLastDeliveredAt',
        'last_success_at' => 'setLastSuccessAt',
        'last_failure_at' => 'setLastFailureAt',
        'last_delivery_status' => 'setLastDeliveryStatus',
        'disabled_at' => 'setDisabledAt',
        'created_at' => 'setCreatedAt',
        'updated_at' => 'setUpdatedAt',
        'secret_masked' => 'setSecretMasked',
        'secret' => 'setSecret'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'id' => 'getId',
        'url' => 'getUrl',
        'description' => 'getDescription',
        'events' => 'getEvents',
        'workspace_scope' => 'getWorkspaceScope',
        'workspace_ids' => 'getWorkspaceIds',
        'api_version' => 'getApiVersion',
        'status' => 'getStatus',
        'consecutive_failures' => 'getConsecutiveFailures',
        'last_delivered_at' => 'getLastDeliveredAt',
        'last_success_at' => 'getLastSuccessAt',
        'last_failure_at' => 'getLastFailureAt',
        'last_delivery_status' => 'getLastDeliveryStatus',
        'disabled_at' => 'getDisabledAt',
        'created_at' => 'getCreatedAt',
        'updated_at' => 'getUpdatedAt',
        'secret_masked' => 'getSecretMasked',
        'secret' => 'getSecret'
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

    public const WORKSPACE_SCOPE_ALL = 'all';
    public const WORKSPACE_SCOPE_ATTACHED = 'attached';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_PAUSED = 'paused';
    public const STATUS_DISABLED = 'disabled';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getWorkspaceScopeAllowableValues()
    {
        return [
            self::WORKSPACE_SCOPE_ALL,
            self::WORKSPACE_SCOPE_ATTACHED,
        ];
    }

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getStatusAllowableValues()
    {
        return [
            self::STATUS_ACTIVE,
            self::STATUS_PAUSED,
            self::STATUS_DISABLED,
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
        $this->setIfExists('url', $data ?? [], null);
        $this->setIfExists('description', $data ?? [], null);
        $this->setIfExists('events', $data ?? [], null);
        $this->setIfExists('workspace_scope', $data ?? [], null);
        $this->setIfExists('workspace_ids', $data ?? [], null);
        $this->setIfExists('api_version', $data ?? [], null);
        $this->setIfExists('status', $data ?? [], null);
        $this->setIfExists('consecutive_failures', $data ?? [], null);
        $this->setIfExists('last_delivered_at', $data ?? [], null);
        $this->setIfExists('last_success_at', $data ?? [], null);
        $this->setIfExists('last_failure_at', $data ?? [], null);
        $this->setIfExists('last_delivery_status', $data ?? [], null);
        $this->setIfExists('disabled_at', $data ?? [], null);
        $this->setIfExists('created_at', $data ?? [], null);
        $this->setIfExists('updated_at', $data ?? [], null);
        $this->setIfExists('secret_masked', $data ?? [], null);
        $this->setIfExists('secret', $data ?? [], null);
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

        $allowedValues = self::getWorkspaceScopeAllowableValues();
        if (!is_null($this->container['workspace_scope']) && !in_array($this->container['workspace_scope'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'workspace_scope', must be one of '%s'",
                $this->container['workspace_scope'],
                implode("', '", $allowedValues)
            );
        }

        $allowedValues = self::getStatusAllowableValues();
        if (!is_null($this->container['status']) && !in_array($this->container['status'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'status', must be one of '%s'",
                $this->container['status'],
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
     * Gets url
     *
     * @return string|null
     */
    public function getUrl(): ?string
    {
        return $this->container['url'];
    }

    /**
     * Sets url
     *
     * @param string|null $url url
     *
     * @return $this
     */
    public function setUrl(?string $url): static
    {
        if (is_null($url)) {
            throw new InvalidArgumentException('non-nullable url cannot be null');
        }
        $this->container['url'] = $url;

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
     * @param string|null $description description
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
     * Gets events
     *
     * @return \Repull\Model\WebhookEventType[]|null
     */
    public function getEvents(): ?array
    {
        return $this->container['events'];
    }

    /**
     * Sets events
     *
     * @param \Repull\Model\WebhookEventType[]|null $events events
     *
     * @return $this
     */
    public function setEvents(?array $events): static
    {
        if (is_null($events)) {
            throw new InvalidArgumentException('non-nullable events cannot be null');
        }
        $this->container['events'] = $events;

        return $this;
    }

    /**
     * Gets workspace_scope
     *
     * @return string|null
     */
    public function getWorkspaceScope(): ?string
    {
        return $this->container['workspace_scope'];
    }

    /**
     * Sets workspace_scope
     *
     * @param string|null $workspace_scope `all`: every workspace's events (your own and every sub-workspace's); `workspaceIds` is `null`. `attached`: only the workspaces in `workspaceIds`, which may be empty — the endpoint then receives nothing.
     *
     * @return $this
     */
    public function setWorkspaceScope(?string $workspace_scope): static
    {
        if (is_null($workspace_scope)) {
            throw new InvalidArgumentException('non-nullable workspace_scope cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['workspace_scope'] = $workspace_scope;

        return $this;
    }

    /**
     * Gets workspace_ids
     *
     * @return string[]|null
     */
    public function getWorkspaceIds(): ?array
    {
        return $this->container['workspace_ids'];
    }

    /**
     * Sets workspace_ids
     *
     * @param string[]|null $workspace_ids With `workspaceScope: \"attached\"`, the workspaces whose events this endpoint receives: your own workspace id and/or sub-workspace ids from `GET /v1/workspaces`; `[]` = none (receives nothing). `null` with `workspaceScope: \"all\"` (every workspace).
     *
     * @return $this
     */
    public function setWorkspaceIds(?array $workspace_ids): static
    {
        if (is_null($workspace_ids)) {
            array_push($this->openAPINullablesSetToNull, 'workspace_ids');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('workspace_ids', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['workspace_ids'] = $workspace_ids;

        return $this;
    }

    /**
     * Gets api_version
     *
     * @return string|null
     */
    public function getApiVersion(): ?string
    {
        return $this->container['api_version'];
    }

    /**
     * Sets api_version
     *
     * @param string|null $api_version api_version
     *
     * @return $this
     */
    public function setApiVersion(?string $api_version): static
    {
        if (is_null($api_version)) {
            throw new InvalidArgumentException('non-nullable api_version cannot be null');
        }
        $this->container['api_version'] = $api_version;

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
     * @param string|null $status status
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
     * Gets consecutive_failures
     *
     * @return int|null
     */
    public function getConsecutiveFailures(): ?int
    {
        return $this->container['consecutive_failures'];
    }

    /**
     * Sets consecutive_failures
     *
     * @param int|null $consecutive_failures consecutive_failures
     *
     * @return $this
     */
    public function setConsecutiveFailures(?int $consecutive_failures): static
    {
        if (is_null($consecutive_failures)) {
            throw new InvalidArgumentException('non-nullable consecutive_failures cannot be null');
        }
        $this->container['consecutive_failures'] = $consecutive_failures;

        return $this;
    }

    /**
     * Gets last_delivered_at
     *
     * @return \DateTime|null
     */
    public function getLastDeliveredAt(): ?\DateTime
    {
        return $this->container['last_delivered_at'];
    }

    /**
     * Sets last_delivered_at
     *
     * @param \DateTime|null $last_delivered_at last_delivered_at
     *
     * @return $this
     */
    public function setLastDeliveredAt(?\DateTime $last_delivered_at): static
    {
        if (is_null($last_delivered_at)) {
            array_push($this->openAPINullablesSetToNull, 'last_delivered_at');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('last_delivered_at', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['last_delivered_at'] = $last_delivered_at;

        return $this;
    }

    /**
     * Gets last_success_at
     *
     * @return \DateTime|null
     */
    public function getLastSuccessAt(): ?\DateTime
    {
        return $this->container['last_success_at'];
    }

    /**
     * Sets last_success_at
     *
     * @param \DateTime|null $last_success_at last_success_at
     *
     * @return $this
     */
    public function setLastSuccessAt(?\DateTime $last_success_at): static
    {
        if (is_null($last_success_at)) {
            array_push($this->openAPINullablesSetToNull, 'last_success_at');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('last_success_at', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['last_success_at'] = $last_success_at;

        return $this;
    }

    /**
     * Gets last_failure_at
     *
     * @return \DateTime|null
     */
    public function getLastFailureAt(): ?\DateTime
    {
        return $this->container['last_failure_at'];
    }

    /**
     * Sets last_failure_at
     *
     * @param \DateTime|null $last_failure_at last_failure_at
     *
     * @return $this
     */
    public function setLastFailureAt(?\DateTime $last_failure_at): static
    {
        if (is_null($last_failure_at)) {
            array_push($this->openAPINullablesSetToNull, 'last_failure_at');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('last_failure_at', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['last_failure_at'] = $last_failure_at;

        return $this;
    }

    /**
     * Gets last_delivery_status
     *
     * @return int|null
     */
    public function getLastDeliveryStatus(): ?int
    {
        return $this->container['last_delivery_status'];
    }

    /**
     * Sets last_delivery_status
     *
     * @param int|null $last_delivery_status last_delivery_status
     *
     * @return $this
     */
    public function setLastDeliveryStatus(?int $last_delivery_status): static
    {
        if (is_null($last_delivery_status)) {
            array_push($this->openAPINullablesSetToNull, 'last_delivery_status');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('last_delivery_status', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['last_delivery_status'] = $last_delivery_status;

        return $this;
    }

    /**
     * Gets disabled_at
     *
     * @return \DateTime|null
     */
    public function getDisabledAt(): ?\DateTime
    {
        return $this->container['disabled_at'];
    }

    /**
     * Sets disabled_at
     *
     * @param \DateTime|null $disabled_at disabled_at
     *
     * @return $this
     */
    public function setDisabledAt(?\DateTime $disabled_at): static
    {
        if (is_null($disabled_at)) {
            array_push($this->openAPINullablesSetToNull, 'disabled_at');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('disabled_at', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['disabled_at'] = $disabled_at;

        return $this;
    }

    /**
     * Gets created_at
     *
     * @return \DateTime|null
     */
    public function getCreatedAt(): ?\DateTime
    {
        return $this->container['created_at'];
    }

    /**
     * Sets created_at
     *
     * @param \DateTime|null $created_at created_at
     *
     * @return $this
     */
    public function setCreatedAt(?\DateTime $created_at): static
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
     * @return \DateTime|null
     */
    public function getUpdatedAt(): ?\DateTime
    {
        return $this->container['updated_at'];
    }

    /**
     * Sets updated_at
     *
     * @param \DateTime|null $updated_at updated_at
     *
     * @return $this
     */
    public function setUpdatedAt(?\DateTime $updated_at): static
    {
        if (is_null($updated_at)) {
            throw new InvalidArgumentException('non-nullable updated_at cannot be null');
        }
        $this->container['updated_at'] = $updated_at;

        return $this;
    }

    /**
     * Gets secret_masked
     *
     * @return string|null
     */
    public function getSecretMasked(): ?string
    {
        return $this->container['secret_masked'];
    }

    /**
     * Sets secret_masked
     *
     * @param string|null $secret_masked secret_masked
     *
     * @return $this
     */
    public function setSecretMasked(?string $secret_masked): static
    {
        if (is_null($secret_masked)) {
            array_push($this->openAPINullablesSetToNull, 'secret_masked');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('secret_masked', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['secret_masked'] = $secret_masked;

        return $this;
    }

    /**
     * Gets secret
     *
     * @return string|null
     */
    public function getSecret(): ?string
    {
        return $this->container['secret'];
    }

    /**
     * Sets secret
     *
     * @param string|null $secret Plaintext signing secret. Only returned by create + rotate. Capture and store securely.
     *
     * @return $this
     */
    public function setSecret(?string $secret): static
    {
        if (is_null($secret)) {
            array_push($this->openAPINullablesSetToNull, 'secret');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('secret', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['secret'] = $secret;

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


