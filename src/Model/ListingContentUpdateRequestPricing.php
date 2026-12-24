<?php
/**
 * ListingContentUpdateRequestPricing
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
 * ListingContentUpdateRequestPricing Class Doc Comment
 *
 * @description The listing&#39;s standing rates. Partial like every other section: only the fields you send are written, and &#x60;null&#x60; clears one.  Changing &#x60;defaultDailyPrice&#x60; or &#x60;weekendPrice&#x60; also moves the nights on the calendar that still carry the old rate and were written by us — a night you or a channel priced yourself is never touched, and neither is a blocked or reserved one. So a price change reaches the calendar without overwriting anyone&#39;s work.  This is still a local write. Publish to send the new rates to a channel.
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class ListingContentUpdateRequestPricing implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'ListingContentUpdateRequest_pricing';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'default_daily_price' => 'float',
        'weekend_price' => 'float',
        'cleaning_fee' => 'float',
        'price_per_extra_guest' => 'float',
        'security_deposit' => 'float',
        'weekly_discount' => 'float',
        'monthly_discount' => 'float',
        'last_minute_discount' => 'float',
        'last_minute_days' => 'int',
        'early_bird_discount' => 'float',
        'early_bird_days' => 'int',
        'guests_included' => 'int',
        'currency' => 'string'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'default_daily_price' => null,
        'weekend_price' => null,
        'cleaning_fee' => null,
        'price_per_extra_guest' => null,
        'security_deposit' => null,
        'weekly_discount' => null,
        'monthly_discount' => null,
        'last_minute_discount' => null,
        'last_minute_days' => null,
        'early_bird_discount' => null,
        'early_bird_days' => null,
        'guests_included' => null,
        'currency' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'default_daily_price' => true,
        'weekend_price' => true,
        'cleaning_fee' => true,
        'price_per_extra_guest' => true,
        'security_deposit' => true,
        'weekly_discount' => true,
        'monthly_discount' => true,
        'last_minute_discount' => true,
        'last_minute_days' => true,
        'early_bird_discount' => true,
        'early_bird_days' => true,
        'guests_included' => true,
        'currency' => true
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
        'default_daily_price' => 'defaultDailyPrice',
        'weekend_price' => 'weekendPrice',
        'cleaning_fee' => 'cleaningFee',
        'price_per_extra_guest' => 'pricePerExtraGuest',
        'security_deposit' => 'securityDeposit',
        'weekly_discount' => 'weeklyDiscount',
        'monthly_discount' => 'monthlyDiscount',
        'last_minute_discount' => 'lastMinuteDiscount',
        'last_minute_days' => 'lastMinuteDays',
        'early_bird_discount' => 'earlyBirdDiscount',
        'early_bird_days' => 'earlyBirdDays',
        'guests_included' => 'guestsIncluded',
        'currency' => 'currency'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'default_daily_price' => 'setDefaultDailyPrice',
        'weekend_price' => 'setWeekendPrice',
        'cleaning_fee' => 'setCleaningFee',
        'price_per_extra_guest' => 'setPricePerExtraGuest',
        'security_deposit' => 'setSecurityDeposit',
        'weekly_discount' => 'setWeeklyDiscount',
        'monthly_discount' => 'setMonthlyDiscount',
        'last_minute_discount' => 'setLastMinuteDiscount',
        'last_minute_days' => 'setLastMinuteDays',
        'early_bird_discount' => 'setEarlyBirdDiscount',
        'early_bird_days' => 'setEarlyBirdDays',
        'guests_included' => 'setGuestsIncluded',
        'currency' => 'setCurrency'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'default_daily_price' => 'getDefaultDailyPrice',
        'weekend_price' => 'getWeekendPrice',
        'cleaning_fee' => 'getCleaningFee',
        'price_per_extra_guest' => 'getPricePerExtraGuest',
        'security_deposit' => 'getSecurityDeposit',
        'weekly_discount' => 'getWeeklyDiscount',
        'monthly_discount' => 'getMonthlyDiscount',
        'last_minute_discount' => 'getLastMinuteDiscount',
        'last_minute_days' => 'getLastMinuteDays',
        'early_bird_discount' => 'getEarlyBirdDiscount',
        'early_bird_days' => 'getEarlyBirdDays',
        'guests_included' => 'getGuestsIncluded',
        'currency' => 'getCurrency'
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
        $this->setIfExists('default_daily_price', $data ?? [], null);
        $this->setIfExists('weekend_price', $data ?? [], null);
        $this->setIfExists('cleaning_fee', $data ?? [], null);
        $this->setIfExists('price_per_extra_guest', $data ?? [], null);
        $this->setIfExists('security_deposit', $data ?? [], null);
        $this->setIfExists('weekly_discount', $data ?? [], null);
        $this->setIfExists('monthly_discount', $data ?? [], null);
        $this->setIfExists('last_minute_discount', $data ?? [], null);
        $this->setIfExists('last_minute_days', $data ?? [], null);
        $this->setIfExists('early_bird_discount', $data ?? [], null);
        $this->setIfExists('early_bird_days', $data ?? [], null);
        $this->setIfExists('guests_included', $data ?? [], null);
        $this->setIfExists('currency', $data ?? [], null);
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

        if (!is_null($this->container['weekly_discount']) && ($this->container['weekly_discount'] > 99)) {
            $invalidProperties[] = "invalid value for 'weekly_discount', must be smaller than or equal to 99.";
        }

        if (!is_null($this->container['weekly_discount']) && ($this->container['weekly_discount'] < 0)) {
            $invalidProperties[] = "invalid value for 'weekly_discount', must be bigger than or equal to 0.";
        }

        if (!is_null($this->container['monthly_discount']) && ($this->container['monthly_discount'] > 99)) {
            $invalidProperties[] = "invalid value for 'monthly_discount', must be smaller than or equal to 99.";
        }

        if (!is_null($this->container['monthly_discount']) && ($this->container['monthly_discount'] < 0)) {
            $invalidProperties[] = "invalid value for 'monthly_discount', must be bigger than or equal to 0.";
        }

        if (!is_null($this->container['last_minute_discount']) && ($this->container['last_minute_discount'] > 99)) {
            $invalidProperties[] = "invalid value for 'last_minute_discount', must be smaller than or equal to 99.";
        }

        if (!is_null($this->container['last_minute_discount']) && ($this->container['last_minute_discount'] < 0)) {
            $invalidProperties[] = "invalid value for 'last_minute_discount', must be bigger than or equal to 0.";
        }

        if (!is_null($this->container['last_minute_days']) && ($this->container['last_minute_days'] < 1)) {
            $invalidProperties[] = "invalid value for 'last_minute_days', must be bigger than or equal to 1.";
        }

        if (!is_null($this->container['early_bird_discount']) && ($this->container['early_bird_discount'] > 99)) {
            $invalidProperties[] = "invalid value for 'early_bird_discount', must be smaller than or equal to 99.";
        }

        if (!is_null($this->container['early_bird_discount']) && ($this->container['early_bird_discount'] < 0)) {
            $invalidProperties[] = "invalid value for 'early_bird_discount', must be bigger than or equal to 0.";
        }

        if (!is_null($this->container['early_bird_days']) && ($this->container['early_bird_days'] < 1)) {
            $invalidProperties[] = "invalid value for 'early_bird_days', must be bigger than or equal to 1.";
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
     * Gets default_daily_price
     *
     * @return float|null
     */
    public function getDefaultDailyPrice(): ?float
    {
        return $this->container['default_daily_price'];
    }

    /**
     * Sets default_daily_price
     *
     * @param float|null $default_daily_price Nightly rate for every night that is not a weekend night.
     *
     * @return $this
     */
    public function setDefaultDailyPrice(?float $default_daily_price): static
    {
        if (is_null($default_daily_price)) {
            array_push($this->openAPINullablesSetToNull, 'default_daily_price');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('default_daily_price', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['default_daily_price'] = $default_daily_price;

        return $this;
    }

    /**
     * Gets weekend_price
     *
     * @return float|null
     */
    public function getWeekendPrice(): ?float
    {
        return $this->container['weekend_price'];
    }

    /**
     * Sets weekend_price
     *
     * @param float|null $weekend_price Nightly rate for Saturday and Sunday nights (UTC).
     *
     * @return $this
     */
    public function setWeekendPrice(?float $weekend_price): static
    {
        if (is_null($weekend_price)) {
            array_push($this->openAPINullablesSetToNull, 'weekend_price');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('weekend_price', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['weekend_price'] = $weekend_price;

        return $this;
    }

    /**
     * Gets cleaning_fee
     *
     * @return float|null
     */
    public function getCleaningFee(): ?float
    {
        return $this->container['cleaning_fee'];
    }

    /**
     * Sets cleaning_fee
     *
     * @param float|null $cleaning_fee cleaning_fee
     *
     * @return $this
     */
    public function setCleaningFee(?float $cleaning_fee): static
    {
        if (is_null($cleaning_fee)) {
            array_push($this->openAPINullablesSetToNull, 'cleaning_fee');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('cleaning_fee', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['cleaning_fee'] = $cleaning_fee;

        return $this;
    }

    /**
     * Gets price_per_extra_guest
     *
     * @return float|null
     */
    public function getPricePerExtraGuest(): ?float
    {
        return $this->container['price_per_extra_guest'];
    }

    /**
     * Sets price_per_extra_guest
     *
     * @param float|null $price_per_extra_guest price_per_extra_guest
     *
     * @return $this
     */
    public function setPricePerExtraGuest(?float $price_per_extra_guest): static
    {
        if (is_null($price_per_extra_guest)) {
            array_push($this->openAPINullablesSetToNull, 'price_per_extra_guest');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('price_per_extra_guest', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['price_per_extra_guest'] = $price_per_extra_guest;

        return $this;
    }

    /**
     * Gets security_deposit
     *
     * @return float|null
     */
    public function getSecurityDeposit(): ?float
    {
        return $this->container['security_deposit'];
    }

    /**
     * Sets security_deposit
     *
     * @param float|null $security_deposit security_deposit
     *
     * @return $this
     */
    public function setSecurityDeposit(?float $security_deposit): static
    {
        if (is_null($security_deposit)) {
            array_push($this->openAPINullablesSetToNull, 'security_deposit');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('security_deposit', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['security_deposit'] = $security_deposit;

        return $this;
    }

    /**
     * Gets weekly_discount
     *
     * @return float|null
     */
    public function getWeeklyDiscount(): ?float
    {
        return $this->container['weekly_discount'];
    }

    /**
     * Sets weekly_discount
     *
     * @param float|null $weekly_discount A percentage, not a fraction: `10` is 10% off a stay of a week or more. A value between 0 and 1 is refused (it would publish as a fraction of one percent) — send `10`, not `0.1`. `0` clears it.
     *
     * @return $this
     */
    public function setWeeklyDiscount(?float $weekly_discount): static
    {
        if (is_null($weekly_discount)) {
            array_push($this->openAPINullablesSetToNull, 'weekly_discount');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('weekly_discount', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }

        if (!is_null($weekly_discount) && ($weekly_discount > 99)) {
            throw new InvalidArgumentException('invalid value for $weekly_discount when calling ListingContentUpdateRequestPricing., must be smaller than or equal to 99.');
        }
        if (!is_null($weekly_discount) && ($weekly_discount < 0)) {
            throw new InvalidArgumentException('invalid value for $weekly_discount when calling ListingContentUpdateRequestPricing., must be bigger than or equal to 0.');
        }

        $this->container['weekly_discount'] = $weekly_discount;

        return $this;
    }

    /**
     * Gets monthly_discount
     *
     * @return float|null
     */
    public function getMonthlyDiscount(): ?float
    {
        return $this->container['monthly_discount'];
    }

    /**
     * Sets monthly_discount
     *
     * @param float|null $monthly_discount A percentage, not a fraction: `20` is 20% off a stay of 28 nights or more. Values between 0 and 1 are refused, as for `weeklyDiscount`.
     *
     * @return $this
     */
    public function setMonthlyDiscount(?float $monthly_discount): static
    {
        if (is_null($monthly_discount)) {
            array_push($this->openAPINullablesSetToNull, 'monthly_discount');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('monthly_discount', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }

        if (!is_null($monthly_discount) && ($monthly_discount > 99)) {
            throw new InvalidArgumentException('invalid value for $monthly_discount when calling ListingContentUpdateRequestPricing., must be smaller than or equal to 99.');
        }
        if (!is_null($monthly_discount) && ($monthly_discount < 0)) {
            throw new InvalidArgumentException('invalid value for $monthly_discount when calling ListingContentUpdateRequestPricing., must be bigger than or equal to 0.');
        }

        $this->container['monthly_discount'] = $monthly_discount;

        return $this;
    }

    /**
     * Gets last_minute_discount
     *
     * @return float|null
     */
    public function getLastMinuteDiscount(): ?float
    {
        return $this->container['last_minute_discount'];
    }

    /**
     * Sets last_minute_discount
     *
     * @param float|null $last_minute_discount A percentage off a stay booked at most `lastMinuteDays` days before check-in. Sent to Airbnb when both are set. `0` removes it.
     *
     * @return $this
     */
    public function setLastMinuteDiscount(?float $last_minute_discount): static
    {
        if (is_null($last_minute_discount)) {
            array_push($this->openAPINullablesSetToNull, 'last_minute_discount');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('last_minute_discount', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }

        if (!is_null($last_minute_discount) && ($last_minute_discount > 99)) {
            throw new InvalidArgumentException('invalid value for $last_minute_discount when calling ListingContentUpdateRequestPricing., must be smaller than or equal to 99.');
        }
        if (!is_null($last_minute_discount) && ($last_minute_discount < 0)) {
            throw new InvalidArgumentException('invalid value for $last_minute_discount when calling ListingContentUpdateRequestPricing., must be bigger than or equal to 0.');
        }

        $this->container['last_minute_discount'] = $last_minute_discount;

        return $this;
    }

    /**
     * Gets last_minute_days
     *
     * @return int|null
     */
    public function getLastMinuteDays(): ?int
    {
        return $this->container['last_minute_days'];
    }

    /**
     * Sets last_minute_days
     *
     * @param int|null $last_minute_days Days before check-in within which `lastMinuteDiscount` applies.
     *
     * @return $this
     */
    public function setLastMinuteDays(?int $last_minute_days): static
    {
        if (is_null($last_minute_days)) {
            array_push($this->openAPINullablesSetToNull, 'last_minute_days');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('last_minute_days', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }

        if (!is_null($last_minute_days) && ($last_minute_days < 1)) {
            throw new InvalidArgumentException('invalid value for $last_minute_days when calling ListingContentUpdateRequestPricing., must be bigger than or equal to 1.');
        }

        $this->container['last_minute_days'] = $last_minute_days;

        return $this;
    }

    /**
     * Gets early_bird_discount
     *
     * @return float|null
     */
    public function getEarlyBirdDiscount(): ?float
    {
        return $this->container['early_bird_discount'];
    }

    /**
     * Sets early_bird_discount
     *
     * @param float|null $early_bird_discount A percentage off a stay booked at least `earlyBirdDays` days before check-in. Sent to Airbnb when both are set. `0` removes it.
     *
     * @return $this
     */
    public function setEarlyBirdDiscount(?float $early_bird_discount): static
    {
        if (is_null($early_bird_discount)) {
            array_push($this->openAPINullablesSetToNull, 'early_bird_discount');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('early_bird_discount', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }

        if (!is_null($early_bird_discount) && ($early_bird_discount > 99)) {
            throw new InvalidArgumentException('invalid value for $early_bird_discount when calling ListingContentUpdateRequestPricing., must be smaller than or equal to 99.');
        }
        if (!is_null($early_bird_discount) && ($early_bird_discount < 0)) {
            throw new InvalidArgumentException('invalid value for $early_bird_discount when calling ListingContentUpdateRequestPricing., must be bigger than or equal to 0.');
        }

        $this->container['early_bird_discount'] = $early_bird_discount;

        return $this;
    }

    /**
     * Gets early_bird_days
     *
     * @return int|null
     */
    public function getEarlyBirdDays(): ?int
    {
        return $this->container['early_bird_days'];
    }

    /**
     * Sets early_bird_days
     *
     * @param int|null $early_bird_days Days before check-in from which `earlyBirdDiscount` applies.
     *
     * @return $this
     */
    public function setEarlyBirdDays(?int $early_bird_days): static
    {
        if (is_null($early_bird_days)) {
            array_push($this->openAPINullablesSetToNull, 'early_bird_days');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('early_bird_days', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }

        if (!is_null($early_bird_days) && ($early_bird_days < 1)) {
            throw new InvalidArgumentException('invalid value for $early_bird_days when calling ListingContentUpdateRequestPricing., must be bigger than or equal to 1.');
        }

        $this->container['early_bird_days'] = $early_bird_days;

        return $this;
    }

    /**
     * Gets guests_included
     *
     * @return int|null
     */
    public function getGuestsIncluded(): ?int
    {
        return $this->container['guests_included'];
    }

    /**
     * Sets guests_included
     *
     * @param int|null $guests_included Guests covered by the nightly rate before `pricePerExtraGuest` applies.
     *
     * @return $this
     */
    public function setGuestsIncluded(?int $guests_included): static
    {
        if (is_null($guests_included)) {
            array_push($this->openAPINullablesSetToNull, 'guests_included');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('guests_included', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['guests_included'] = $guests_included;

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
     * @param string|null $currency ISO 4217, e.g. `USD`.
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


