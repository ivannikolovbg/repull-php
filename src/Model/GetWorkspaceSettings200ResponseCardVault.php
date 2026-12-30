<?php
/**
 * GetWorkspaceSettings200ResponseCardVault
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
 * GetWorkspaceSettings200ResponseCardVault Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class GetWorkspaceSettings200ResponseCardVault implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'get_workspace_settings_200_response_cardVault';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'enabled' => 'bool',
        'status' => 'string',
        'enabled_at' => '\DateTime',
        'enabled_by' => 'string',
        'delete_after_days' => 'int',
        'suspended_reason' => 'string',
        'pay_url' => 'string',
        'price_per_card' => '\Repull\Model\GetWorkspaceSettings200ResponseCardVaultPricePerCard',
        'cards_to_tokenize' => 'int',
        'tokenized_now' => 'int',
        'usage' => '\Repull\Model\GetWorkspaceSettings200ResponseCardVaultUsage',
        'docs_url' => 'string'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'enabled' => null,
        'status' => null,
        'enabled_at' => 'date-time',
        'enabled_by' => null,
        'delete_after_days' => null,
        'suspended_reason' => null,
        'pay_url' => null,
        'price_per_card' => null,
        'cards_to_tokenize' => null,
        'tokenized_now' => null,
        'usage' => null,
        'docs_url' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'enabled' => false,
        'status' => false,
        'enabled_at' => true,
        'enabled_by' => true,
        'delete_after_days' => true,
        'suspended_reason' => true,
        'pay_url' => true,
        'price_per_card' => false,
        'cards_to_tokenize' => false,
        'tokenized_now' => false,
        'usage' => false,
        'docs_url' => false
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
        'enabled' => 'enabled',
        'status' => 'status',
        'enabled_at' => 'enabledAt',
        'enabled_by' => 'enabledBy',
        'delete_after_days' => 'deleteAfterDays',
        'suspended_reason' => 'suspendedReason',
        'pay_url' => 'payUrl',
        'price_per_card' => 'pricePerCard',
        'cards_to_tokenize' => 'cardsToTokenize',
        'tokenized_now' => 'tokenizedNow',
        'usage' => 'usage',
        'docs_url' => 'docsUrl'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'enabled' => 'setEnabled',
        'status' => 'setStatus',
        'enabled_at' => 'setEnabledAt',
        'enabled_by' => 'setEnabledBy',
        'delete_after_days' => 'setDeleteAfterDays',
        'suspended_reason' => 'setSuspendedReason',
        'pay_url' => 'setPayUrl',
        'price_per_card' => 'setPricePerCard',
        'cards_to_tokenize' => 'setCardsToTokenize',
        'tokenized_now' => 'setTokenizedNow',
        'usage' => 'setUsage',
        'docs_url' => 'setDocsUrl'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'enabled' => 'getEnabled',
        'status' => 'getStatus',
        'enabled_at' => 'getEnabledAt',
        'enabled_by' => 'getEnabledBy',
        'delete_after_days' => 'getDeleteAfterDays',
        'suspended_reason' => 'getSuspendedReason',
        'pay_url' => 'getPayUrl',
        'price_per_card' => 'getPricePerCard',
        'cards_to_tokenize' => 'getCardsToTokenize',
        'tokenized_now' => 'getTokenizedNow',
        'usage' => 'getUsage',
        'docs_url' => 'getDocsUrl'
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

    public const STATUS_OFF = 'off';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUSPENDED = 'suspended';
    public const SUSPENDED_REASON_PAYMENT_FAILED = 'payment_failed';
    public const SUSPENDED_REASON_SUBSCRIPTION_CANCELLED = 'subscription_cancelled';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getStatusAllowableValues()
    {
        return [
            self::STATUS_OFF,
            self::STATUS_ACTIVE,
            self::STATUS_SUSPENDED,
        ];
    }

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getSuspendedReasonAllowableValues()
    {
        return [
            self::SUSPENDED_REASON_PAYMENT_FAILED,
            self::SUSPENDED_REASON_SUBSCRIPTION_CANCELLED,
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
        $this->setIfExists('enabled', $data ?? [], null);
        $this->setIfExists('status', $data ?? [], null);
        $this->setIfExists('enabled_at', $data ?? [], null);
        $this->setIfExists('enabled_by', $data ?? [], null);
        $this->setIfExists('delete_after_days', $data ?? [], null);
        $this->setIfExists('suspended_reason', $data ?? [], null);
        $this->setIfExists('pay_url', $data ?? [], null);
        $this->setIfExists('price_per_card', $data ?? [], null);
        $this->setIfExists('cards_to_tokenize', $data ?? [], null);
        $this->setIfExists('tokenized_now', $data ?? [], null);
        $this->setIfExists('usage', $data ?? [], null);
        $this->setIfExists('docs_url', $data ?? [], null);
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

        if ($this->container['enabled'] === null) {
            $invalidProperties[] = "'enabled' can't be null";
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

        if ($this->container['enabled_at'] === null && !$this->isNullableSetToNull('enabled_at')) {
            $invalidProperties[] = "'enabled_at' is required";
        }
        if ($this->container['enabled_by'] === null && !$this->isNullableSetToNull('enabled_by')) {
            $invalidProperties[] = "'enabled_by' is required";
        }
        if ($this->container['delete_after_days'] === null && !$this->isNullableSetToNull('delete_after_days')) {
            $invalidProperties[] = "'delete_after_days' is required";
        }
        if ($this->container['suspended_reason'] === null && !$this->isNullableSetToNull('suspended_reason')) {
            $invalidProperties[] = "'suspended_reason' is required";
        }
        $allowedValues = self::getSuspendedReasonAllowableValues();
        if (!is_null($this->container['suspended_reason']) && !in_array($this->container['suspended_reason'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'suspended_reason', must be one of '%s'",
                $this->container['suspended_reason'],
                implode("', '", $allowedValues)
            );
        }

        if ($this->container['pay_url'] === null && !$this->isNullableSetToNull('pay_url')) {
            $invalidProperties[] = "'pay_url' is required";
        }
        if ($this->container['price_per_card'] === null) {
            $invalidProperties[] = "'price_per_card' can't be null";
        }
        if ($this->container['docs_url'] === null) {
            $invalidProperties[] = "'docs_url' can't be null";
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
     * Gets enabled
     *
     * @return bool
     */
    public function getEnabled(): bool
    {
        return $this->container['enabled'];
    }

    /**
     * Sets enabled
     *
     * @param bool $enabled Whether the card vault is on for this workspace (and its sub-workspaces).
     *
     * @return $this
     */
    public function setEnabled(bool $enabled): static
    {
        if (is_null($enabled)) {
            throw new InvalidArgumentException('non-nullable enabled cannot be null');
        }
        $this->container['enabled'] = $enabled;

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
     * @param string $status `suspended`: a Repull invoice is unpaid — no new cards are tokenized and reveals are refused until it is paid.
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
     * Gets enabled_at
     *
     * @return \DateTime|null
     */
    public function getEnabledAt(): ?\DateTime
    {
        return $this->container['enabled_at'];
    }

    /**
     * Sets enabled_at
     *
     * @param \DateTime|null $enabled_at enabled_at
     *
     * @return $this
     */
    public function setEnabledAt(?\DateTime $enabled_at): static
    {
        if (is_null($enabled_at)) {
            array_push($this->openAPINullablesSetToNull, 'enabled_at');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('enabled_at', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['enabled_at'] = $enabled_at;

        return $this;
    }

    /**
     * Gets enabled_by
     *
     * @return string|null
     */
    public function getEnabledBy(): ?string
    {
        return $this->container['enabled_by'];
    }

    /**
     * Sets enabled_by
     *
     * @param string|null $enabled_by `apiKey:<id>` or `user:<id>`.
     *
     * @return $this
     */
    public function setEnabledBy(?string $enabled_by): static
    {
        if (is_null($enabled_by)) {
            array_push($this->openAPINullablesSetToNull, 'enabled_by');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('enabled_by', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['enabled_by'] = $enabled_by;

        return $this;
    }

    /**
     * Gets delete_after_days
     *
     * @return int|null
     */
    public function getDeleteAfterDays(): ?int
    {
        return $this->container['delete_after_days'];
    }

    /**
     * Sets delete_after_days
     *
     * @param int|null $delete_after_days Days after check-out before a card is deleted automatically. `null` keeps cards. Default 30.
     *
     * @return $this
     */
    public function setDeleteAfterDays(?int $delete_after_days): static
    {
        if (is_null($delete_after_days)) {
            array_push($this->openAPINullablesSetToNull, 'delete_after_days');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('delete_after_days', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['delete_after_days'] = $delete_after_days;

        return $this;
    }

    /**
     * Gets suspended_reason
     *
     * @return string|null
     */
    public function getSuspendedReason(): ?string
    {
        return $this->container['suspended_reason'];
    }

    /**
     * Sets suspended_reason
     *
     * @param string|null $suspended_reason suspended_reason
     *
     * @return $this
     */
    public function setSuspendedReason(?string $suspended_reason): static
    {
        if (is_null($suspended_reason)) {
            array_push($this->openAPINullablesSetToNull, 'suspended_reason');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('suspended_reason', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['suspended_reason'] = $suspended_reason;

        return $this;
    }

    /**
     * Gets pay_url
     *
     * @return string|null
     */
    public function getPayUrl(): ?string
    {
        return $this->container['pay_url'];
    }

    /**
     * Sets pay_url
     *
     * @param string|null $pay_url Where to pay the unpaid invoice, while suspended.
     *
     * @return $this
     */
    public function setPayUrl(?string $pay_url): static
    {
        if (is_null($pay_url)) {
            array_push($this->openAPINullablesSetToNull, 'pay_url');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('pay_url', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['pay_url'] = $pay_url;

        return $this;
    }

    /**
     * Gets price_per_card
     *
     * @return \Repull\Model\GetWorkspaceSettings200ResponseCardVaultPricePerCard
     */
    public function getPricePerCard(): \Repull\Model\GetWorkspaceSettings200ResponseCardVaultPricePerCard
    {
        return $this->container['price_per_card'];
    }

    /**
     * Sets price_per_card
     *
     * @param \Repull\Model\GetWorkspaceSettings200ResponseCardVaultPricePerCard $price_per_card price_per_card
     *
     * @return $this
     */
    public function setPricePerCard(\Repull\Model\GetWorkspaceSettings200ResponseCardVaultPricePerCard $price_per_card): static
    {
        if (is_null($price_per_card)) {
            throw new InvalidArgumentException('non-nullable price_per_card cannot be null');
        }
        $this->container['price_per_card'] = $price_per_card;

        return $this;
    }

    /**
     * Gets cards_to_tokenize
     *
     * @return int|null
     */
    public function getCardsToTokenize(): ?int
    {
        return $this->container['cards_to_tokenize'];
    }

    /**
     * Sets cards_to_tokenize
     *
     * @param int|null $cards_to_tokenize While off: how many stored cards (current and future stays) turning it on would tokenize now, billed once each.
     *
     * @return $this
     */
    public function setCardsToTokenize(?int $cards_to_tokenize): static
    {
        if (is_null($cards_to_tokenize)) {
            throw new InvalidArgumentException('non-nullable cards_to_tokenize cannot be null');
        }
        $this->container['cards_to_tokenize'] = $cards_to_tokenize;

        return $this;
    }

    /**
     * Gets tokenized_now
     *
     * @return int|null
     */
    public function getTokenizedNow(): ?int
    {
        return $this->container['tokenized_now'];
    }

    /**
     * Sets tokenized_now
     *
     * @param int|null $tokenized_now On the PATCH that turned it on: how many stored cards were tokenized at once.
     *
     * @return $this
     */
    public function setTokenizedNow(?int $tokenized_now): static
    {
        if (is_null($tokenized_now)) {
            throw new InvalidArgumentException('non-nullable tokenized_now cannot be null');
        }
        $this->container['tokenized_now'] = $tokenized_now;

        return $this;
    }

    /**
     * Gets usage
     *
     * @return \Repull\Model\GetWorkspaceSettings200ResponseCardVaultUsage|null
     */
    public function getUsage(): ?\Repull\Model\GetWorkspaceSettings200ResponseCardVaultUsage
    {
        return $this->container['usage'];
    }

    /**
     * Sets usage
     *
     * @param \Repull\Model\GetWorkspaceSettings200ResponseCardVaultUsage|null $usage usage
     *
     * @return $this
     */
    public function setUsage(?\Repull\Model\GetWorkspaceSettings200ResponseCardVaultUsage $usage): static
    {
        if (is_null($usage)) {
            throw new InvalidArgumentException('non-nullable usage cannot be null');
        }
        $this->container['usage'] = $usage;

        return $this;
    }

    /**
     * Gets docs_url
     *
     * @return string
     */
    public function getDocsUrl(): string
    {
        return $this->container['docs_url'];
    }

    /**
     * Sets docs_url
     *
     * @param string $docs_url docs_url
     *
     * @return $this
     */
    public function setDocsUrl(string $docs_url): static
    {
        if (is_null($docs_url)) {
            throw new InvalidArgumentException('non-nullable docs_url cannot be null');
        }
        $this->container['docs_url'] = $docs_url;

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


