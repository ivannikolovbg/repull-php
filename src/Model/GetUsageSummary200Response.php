<?php
/**
 * GetUsageSummary200Response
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
 * GetUsageSummary200Response Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class GetUsageSummary200Response implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'get_usage_summary_200_response';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'tier' => 'string',
        'limits' => '\Repull\Model\GetUsageSummary200ResponseLimits',
        'used' => '\Repull\Model\GetUsageSummary200ResponseUsed',
        'remaining' => '\Repull\Model\GetUsageSummary200ResponseRemaining',
        'credits' => '\Repull\Model\GetUsageSummary200ResponseCredits',
        'spend_cap' => '\Repull\Model\SpendCap',
        'daily_resets_at' => '\DateTime',
        'resets_at' => '\DateTime',
        'breakdown' => '\Repull\Model\GetUsageSummary200ResponseBreakdownInner[]',
        'timeline' => '\Repull\Model\GetUsageSummary200ResponseTimelineInner[]',
        'status_distribution' => '\Repull\Model\GetUsageSummary200ResponseStatusDistribution',
        'totals' => '\Repull\Model\GetUsageSummary200ResponseTotals',
        'range' => 'string',
        'plan_notice' => '\Repull\Model\PlanNotice',
        'billing_notice' => '\Repull\Model\BillingNotice'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'tier' => null,
        'limits' => null,
        'used' => null,
        'remaining' => null,
        'credits' => null,
        'spend_cap' => null,
        'daily_resets_at' => 'date-time',
        'resets_at' => 'date-time',
        'breakdown' => null,
        'timeline' => null,
        'status_distribution' => null,
        'totals' => null,
        'range' => null,
        'plan_notice' => null,
        'billing_notice' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'tier' => false,
        'limits' => false,
        'used' => false,
        'remaining' => false,
        'credits' => false,
        'spend_cap' => false,
        'daily_resets_at' => false,
        'resets_at' => false,
        'breakdown' => false,
        'timeline' => false,
        'status_distribution' => false,
        'totals' => false,
        'range' => false,
        'plan_notice' => false,
        'billing_notice' => false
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
        'tier' => 'tier',
        'limits' => 'limits',
        'used' => 'used',
        'remaining' => 'remaining',
        'credits' => 'credits',
        'spend_cap' => 'spendCap',
        'daily_resets_at' => 'dailyResetsAt',
        'resets_at' => 'resetsAt',
        'breakdown' => 'breakdown',
        'timeline' => 'timeline',
        'status_distribution' => 'statusDistribution',
        'totals' => 'totals',
        'range' => 'range',
        'plan_notice' => 'planNotice',
        'billing_notice' => 'billingNotice'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'tier' => 'setTier',
        'limits' => 'setLimits',
        'used' => 'setUsed',
        'remaining' => 'setRemaining',
        'credits' => 'setCredits',
        'spend_cap' => 'setSpendCap',
        'daily_resets_at' => 'setDailyResetsAt',
        'resets_at' => 'setResetsAt',
        'breakdown' => 'setBreakdown',
        'timeline' => 'setTimeline',
        'status_distribution' => 'setStatusDistribution',
        'totals' => 'setTotals',
        'range' => 'setRange',
        'plan_notice' => 'setPlanNotice',
        'billing_notice' => 'setBillingNotice'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'tier' => 'getTier',
        'limits' => 'getLimits',
        'used' => 'getUsed',
        'remaining' => 'getRemaining',
        'credits' => 'getCredits',
        'spend_cap' => 'getSpendCap',
        'daily_resets_at' => 'getDailyResetsAt',
        'resets_at' => 'getResetsAt',
        'breakdown' => 'getBreakdown',
        'timeline' => 'getTimeline',
        'status_distribution' => 'getStatusDistribution',
        'totals' => 'getTotals',
        'range' => 'getRange',
        'plan_notice' => 'getPlanNotice',
        'billing_notice' => 'getBillingNotice'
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
        $this->setIfExists('tier', $data ?? [], null);
        $this->setIfExists('limits', $data ?? [], null);
        $this->setIfExists('used', $data ?? [], null);
        $this->setIfExists('remaining', $data ?? [], null);
        $this->setIfExists('credits', $data ?? [], null);
        $this->setIfExists('spend_cap', $data ?? [], null);
        $this->setIfExists('daily_resets_at', $data ?? [], null);
        $this->setIfExists('resets_at', $data ?? [], null);
        $this->setIfExists('breakdown', $data ?? [], null);
        $this->setIfExists('timeline', $data ?? [], null);
        $this->setIfExists('status_distribution', $data ?? [], null);
        $this->setIfExists('totals', $data ?? [], null);
        $this->setIfExists('range', $data ?? [], null);
        $this->setIfExists('plan_notice', $data ?? [], null);
        $this->setIfExists('billing_notice', $data ?? [], null);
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
     * Gets tier
     *
     * @return string|null
     */
    public function getTier(): ?string
    {
        return $this->container['tier'];
    }

    /**
     * Sets tier
     *
     * @param string|null $tier tier
     *
     * @return $this
     */
    public function setTier(?string $tier): static
    {
        if (is_null($tier)) {
            throw new InvalidArgumentException('non-nullable tier cannot be null');
        }
        $this->container['tier'] = $tier;

        return $this;
    }

    /**
     * Gets limits
     *
     * @return \Repull\Model\GetUsageSummary200ResponseLimits|null
     */
    public function getLimits(): ?\Repull\Model\GetUsageSummary200ResponseLimits
    {
        return $this->container['limits'];
    }

    /**
     * Sets limits
     *
     * @param \Repull\Model\GetUsageSummary200ResponseLimits|null $limits limits
     *
     * @return $this
     */
    public function setLimits(?\Repull\Model\GetUsageSummary200ResponseLimits $limits): static
    {
        if (is_null($limits)) {
            throw new InvalidArgumentException('non-nullable limits cannot be null');
        }
        $this->container['limits'] = $limits;

        return $this;
    }

    /**
     * Gets used
     *
     * @return \Repull\Model\GetUsageSummary200ResponseUsed|null
     */
    public function getUsed(): ?\Repull\Model\GetUsageSummary200ResponseUsed
    {
        return $this->container['used'];
    }

    /**
     * Sets used
     *
     * @param \Repull\Model\GetUsageSummary200ResponseUsed|null $used used
     *
     * @return $this
     */
    public function setUsed(?\Repull\Model\GetUsageSummary200ResponseUsed $used): static
    {
        if (is_null($used)) {
            throw new InvalidArgumentException('non-nullable used cannot be null');
        }
        $this->container['used'] = $used;

        return $this;
    }

    /**
     * Gets remaining
     *
     * @return \Repull\Model\GetUsageSummary200ResponseRemaining|null
     */
    public function getRemaining(): ?\Repull\Model\GetUsageSummary200ResponseRemaining
    {
        return $this->container['remaining'];
    }

    /**
     * Sets remaining
     *
     * @param \Repull\Model\GetUsageSummary200ResponseRemaining|null $remaining remaining
     *
     * @return $this
     */
    public function setRemaining(?\Repull\Model\GetUsageSummary200ResponseRemaining $remaining): static
    {
        if (is_null($remaining)) {
            throw new InvalidArgumentException('non-nullable remaining cannot be null');
        }
        $this->container['remaining'] = $remaining;

        return $this;
    }

    /**
     * Gets credits
     *
     * @return \Repull\Model\GetUsageSummary200ResponseCredits|null
     */
    public function getCredits(): ?\Repull\Model\GetUsageSummary200ResponseCredits
    {
        return $this->container['credits'];
    }

    /**
     * Sets credits
     *
     * @param \Repull\Model\GetUsageSummary200ResponseCredits|null $credits credits
     *
     * @return $this
     */
    public function setCredits(?\Repull\Model\GetUsageSummary200ResponseCredits $credits): static
    {
        if (is_null($credits)) {
            throw new InvalidArgumentException('non-nullable credits cannot be null');
        }
        $this->container['credits'] = $credits;

        return $this;
    }

    /**
     * Gets spend_cap
     *
     * @return \Repull\Model\SpendCap|null
     */
    public function getSpendCap(): ?\Repull\Model\SpendCap
    {
        return $this->container['spend_cap'];
    }

    /**
     * Sets spend_cap
     *
     * @param \Repull\Model\SpendCap|null $spend_cap spend_cap
     *
     * @return $this
     */
    public function setSpendCap(?\Repull\Model\SpendCap $spend_cap): static
    {
        if (is_null($spend_cap)) {
            throw new InvalidArgumentException('non-nullable spend_cap cannot be null');
        }
        $this->container['spend_cap'] = $spend_cap;

        return $this;
    }

    /**
     * Gets daily_resets_at
     *
     * @return \DateTime|null
     */
    public function getDailyResetsAt(): ?\DateTime
    {
        return $this->container['daily_resets_at'];
    }

    /**
     * Sets daily_resets_at
     *
     * @param \DateTime|null $daily_resets_at daily_resets_at
     *
     * @return $this
     */
    public function setDailyResetsAt(?\DateTime $daily_resets_at): static
    {
        if (is_null($daily_resets_at)) {
            throw new InvalidArgumentException('non-nullable daily_resets_at cannot be null');
        }
        $this->container['daily_resets_at'] = $daily_resets_at;

        return $this;
    }

    /**
     * Gets resets_at
     *
     * @return \DateTime|null
     */
    public function getResetsAt(): ?\DateTime
    {
        return $this->container['resets_at'];
    }

    /**
     * Sets resets_at
     *
     * @param \DateTime|null $resets_at resets_at
     *
     * @return $this
     */
    public function setResetsAt(?\DateTime $resets_at): static
    {
        if (is_null($resets_at)) {
            throw new InvalidArgumentException('non-nullable resets_at cannot be null');
        }
        $this->container['resets_at'] = $resets_at;

        return $this;
    }

    /**
     * Gets breakdown
     *
     * @return \Repull\Model\GetUsageSummary200ResponseBreakdownInner[]|null
     */
    public function getBreakdown(): ?array
    {
        return $this->container['breakdown'];
    }

    /**
     * Sets breakdown
     *
     * @param \Repull\Model\GetUsageSummary200ResponseBreakdownInner[]|null $breakdown breakdown
     *
     * @return $this
     */
    public function setBreakdown(?array $breakdown): static
    {
        if (is_null($breakdown)) {
            throw new InvalidArgumentException('non-nullable breakdown cannot be null');
        }
        $this->container['breakdown'] = $breakdown;

        return $this;
    }

    /**
     * Gets timeline
     *
     * @return \Repull\Model\GetUsageSummary200ResponseTimelineInner[]|null
     */
    public function getTimeline(): ?array
    {
        return $this->container['timeline'];
    }

    /**
     * Sets timeline
     *
     * @param \Repull\Model\GetUsageSummary200ResponseTimelineInner[]|null $timeline timeline
     *
     * @return $this
     */
    public function setTimeline(?array $timeline): static
    {
        if (is_null($timeline)) {
            throw new InvalidArgumentException('non-nullable timeline cannot be null');
        }
        $this->container['timeline'] = $timeline;

        return $this;
    }

    /**
     * Gets status_distribution
     *
     * @return \Repull\Model\GetUsageSummary200ResponseStatusDistribution|null
     */
    public function getStatusDistribution(): ?\Repull\Model\GetUsageSummary200ResponseStatusDistribution
    {
        return $this->container['status_distribution'];
    }

    /**
     * Sets status_distribution
     *
     * @param \Repull\Model\GetUsageSummary200ResponseStatusDistribution|null $status_distribution status_distribution
     *
     * @return $this
     */
    public function setStatusDistribution(?\Repull\Model\GetUsageSummary200ResponseStatusDistribution $status_distribution): static
    {
        if (is_null($status_distribution)) {
            throw new InvalidArgumentException('non-nullable status_distribution cannot be null');
        }
        $this->container['status_distribution'] = $status_distribution;

        return $this;
    }

    /**
     * Gets totals
     *
     * @return \Repull\Model\GetUsageSummary200ResponseTotals|null
     */
    public function getTotals(): ?\Repull\Model\GetUsageSummary200ResponseTotals
    {
        return $this->container['totals'];
    }

    /**
     * Sets totals
     *
     * @param \Repull\Model\GetUsageSummary200ResponseTotals|null $totals totals
     *
     * @return $this
     */
    public function setTotals(?\Repull\Model\GetUsageSummary200ResponseTotals $totals): static
    {
        if (is_null($totals)) {
            throw new InvalidArgumentException('non-nullable totals cannot be null');
        }
        $this->container['totals'] = $totals;

        return $this;
    }

    /**
     * Gets range
     *
     * @return string|null
     */
    public function getRange(): ?string
    {
        return $this->container['range'];
    }

    /**
     * Sets range
     *
     * @param string|null $range range
     *
     * @return $this
     */
    public function setRange(?string $range): static
    {
        if (is_null($range)) {
            throw new InvalidArgumentException('non-nullable range cannot be null');
        }
        $this->container['range'] = $range;

        return $this;
    }

    /**
     * Gets plan_notice
     *
     * @return \Repull\Model\PlanNotice|null
     */
    public function getPlanNotice(): ?\Repull\Model\PlanNotice
    {
        return $this->container['plan_notice'];
    }

    /**
     * Sets plan_notice
     *
     * @param \Repull\Model\PlanNotice|null $plan_notice plan_notice
     *
     * @return $this
     */
    public function setPlanNotice(?\Repull\Model\PlanNotice $plan_notice): static
    {
        if (is_null($plan_notice)) {
            throw new InvalidArgumentException('non-nullable plan_notice cannot be null');
        }
        $this->container['plan_notice'] = $plan_notice;

        return $this;
    }

    /**
     * Gets billing_notice
     *
     * @return \Repull\Model\BillingNotice|null
     */
    public function getBillingNotice(): ?\Repull\Model\BillingNotice
    {
        return $this->container['billing_notice'];
    }

    /**
     * Sets billing_notice
     *
     * @param \Repull\Model\BillingNotice|null $billing_notice billing_notice
     *
     * @return $this
     */
    public function setBillingNotice(?\Repull\Model\BillingNotice $billing_notice): static
    {
        if (is_null($billing_notice)) {
            throw new InvalidArgumentException('non-nullable billing_notice cannot be null');
        }
        $this->container['billing_notice'] = $billing_notice;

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


