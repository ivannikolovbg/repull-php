<?php
/**
 * PlanNotice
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
 * PlanNotice Class Doc Comment
 *
 * @description Added to the body of EVERY JSON response (success or error, except bare arrays and 5xx) while the workspace is connected to more listings than its plan lets it use — so a developer reading any payload, or an AI assistant relaying it, sees it. Connect keeps every listing it finds, but on a capped plan only as many as the plan allows are active; the rest are held back inactive and keep syncing. The same responses also carry the &#x60;X-Repull-Listings-Held-Back&#x60; and &#x60;X-Repull-Active-Listing-Limit&#x60; headers. All data for a held-back listing (reservations, messages, calendar, transactions, payouts, reviews) is hidden until it is activated. Using a held-back listing answers &#x60;403 listing_inactive&#x60; with &#x60;reason: \&quot;plan_limit\&quot;&#x60;. Tell the user: they can see the held-back listings with &#x60;GET /v1/listings?status&#x3D;all&#x60;, choose which are active with &#x60;POST /v1/listings/status&#x60;, or upgrade.
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class PlanNotice implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'PlanNotice';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'code' => 'string',
        'active_listing_count' => 'int',
        'listings_held_back' => 'int',
        'active_listing_limit' => 'int',
        'message' => 'string',
        'fix' => 'string',
        'billing_url' => 'string',
        'starter_listings' => 'int',
        'starter_monthly_price' => 'float',
        'checkout_url' => 'string'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'code' => null,
        'active_listing_count' => null,
        'listings_held_back' => null,
        'active_listing_limit' => null,
        'message' => null,
        'fix' => null,
        'billing_url' => 'uri',
        'starter_listings' => null,
        'starter_monthly_price' => null,
        'checkout_url' => 'uri'
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'code' => false,
        'active_listing_count' => false,
        'listings_held_back' => false,
        'active_listing_limit' => true,
        'message' => false,
        'fix' => false,
        'billing_url' => false,
        'starter_listings' => false,
        'starter_monthly_price' => false,
        'checkout_url' => false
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
        'code' => 'code',
        'active_listing_count' => 'activeListingCount',
        'listings_held_back' => 'listingsHeldBack',
        'active_listing_limit' => 'activeListingLimit',
        'message' => 'message',
        'fix' => 'fix',
        'billing_url' => 'billingUrl',
        'starter_listings' => 'starterListings',
        'starter_monthly_price' => 'starterMonthlyPrice',
        'checkout_url' => 'checkoutUrl'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'code' => 'setCode',
        'active_listing_count' => 'setActiveListingCount',
        'listings_held_back' => 'setListingsHeldBack',
        'active_listing_limit' => 'setActiveListingLimit',
        'message' => 'setMessage',
        'fix' => 'setFix',
        'billing_url' => 'setBillingUrl',
        'starter_listings' => 'setStarterListings',
        'starter_monthly_price' => 'setStarterMonthlyPrice',
        'checkout_url' => 'setCheckoutUrl'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'code' => 'getCode',
        'active_listing_count' => 'getActiveListingCount',
        'listings_held_back' => 'getListingsHeldBack',
        'active_listing_limit' => 'getActiveListingLimit',
        'message' => 'getMessage',
        'fix' => 'getFix',
        'billing_url' => 'getBillingUrl',
        'starter_listings' => 'getStarterListings',
        'starter_monthly_price' => 'getStarterMonthlyPrice',
        'checkout_url' => 'getCheckoutUrl'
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

    public const CODE_LISTINGS_HELD_BACK = 'listings_held_back';
    public const CODE_LISTINGS_OVER_PLAN = 'listings_over_plan';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getCodeAllowableValues()
    {
        return [
            self::CODE_LISTINGS_HELD_BACK,
            self::CODE_LISTINGS_OVER_PLAN,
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
        $this->setIfExists('code', $data ?? [], null);
        $this->setIfExists('active_listing_count', $data ?? [], null);
        $this->setIfExists('listings_held_back', $data ?? [], null);
        $this->setIfExists('active_listing_limit', $data ?? [], null);
        $this->setIfExists('message', $data ?? [], null);
        $this->setIfExists('fix', $data ?? [], null);
        $this->setIfExists('billing_url', $data ?? [], null);
        $this->setIfExists('starter_listings', $data ?? [], null);
        $this->setIfExists('starter_monthly_price', $data ?? [], null);
        $this->setIfExists('checkout_url', $data ?? [], null);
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

        if ($this->container['code'] === null) {
            $invalidProperties[] = "'code' can't be null";
        }
        $allowedValues = self::getCodeAllowableValues();
        if (!is_null($this->container['code']) && !in_array($this->container['code'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'code', must be one of '%s'",
                $this->container['code'],
                implode("', '", $allowedValues)
            );
        }

        if ($this->container['listings_held_back'] === null) {
            $invalidProperties[] = "'listings_held_back' can't be null";
        }
        if ($this->container['active_listing_limit'] === null && !$this->isNullableSetToNull('active_listing_limit')) {
            $invalidProperties[] = "'active_listing_limit' is required";
        }
        if ($this->container['message'] === null) {
            $invalidProperties[] = "'message' can't be null";
        }
        if ($this->container['fix'] === null) {
            $invalidProperties[] = "'fix' can't be null";
        }
        if ($this->container['billing_url'] === null) {
            $invalidProperties[] = "'billing_url' can't be null";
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
     * Gets code
     *
     * @return string
     */
    public function getCode(): string
    {
        return $this->container['code'];
    }

    /**
     * Sets code
     *
     * @param string $code \"listings_held_back\": some connected listings are held inactive by the plan. \"listings_over_plan\": more listings are active than the plan includes (after a downgrade). Neither blocks any call.
     *
     * @return $this
     */
    public function setCode(string $code): static
    {
        if (is_null($code)) {
            throw new InvalidArgumentException('non-nullable code cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['code'] = $code;

        return $this;
    }

    /**
     * Gets active_listing_count
     *
     * @return int|null
     */
    public function getActiveListingCount(): ?int
    {
        return $this->container['active_listing_count'];
    }

    /**
     * Sets active_listing_count
     *
     * @param int|null $active_listing_count Active listings right now. Only when the code is \"listings_over_plan\".
     *
     * @return $this
     */
    public function setActiveListingCount(?int $active_listing_count): static
    {
        if (is_null($active_listing_count)) {
            throw new InvalidArgumentException('non-nullable active_listing_count cannot be null');
        }
        $this->container['active_listing_count'] = $active_listing_count;

        return $this;
    }

    /**
     * Gets listings_held_back
     *
     * @return int
     */
    public function getListingsHeldBack(): int
    {
        return $this->container['listings_held_back'];
    }

    /**
     * Sets listings_held_back
     *
     * @param int $listings_held_back Connected listings kept inactive because of the plan.
     *
     * @return $this
     */
    public function setListingsHeldBack(int $listings_held_back): static
    {
        if (is_null($listings_held_back)) {
            throw new InvalidArgumentException('non-nullable listings_held_back cannot be null');
        }
        $this->container['listings_held_back'] = $listings_held_back;

        return $this;
    }

    /**
     * Gets active_listing_limit
     *
     * @return int|null
     */
    public function getActiveListingLimit(): ?int
    {
        return $this->container['active_listing_limit'];
    }

    /**
     * Sets active_listing_limit
     *
     * @param int|null $active_listing_limit The plan's cap on active listings.
     *
     * @return $this
     */
    public function setActiveListingLimit(?int $active_listing_limit): static
    {
        if (is_null($active_listing_limit)) {
            array_push($this->openAPINullablesSetToNull, 'active_listing_limit');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('active_listing_limit', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['active_listing_limit'] = $active_listing_limit;

        return $this;
    }

    /**
     * Gets message
     *
     * @return string
     */
    public function getMessage(): string
    {
        return $this->container['message'];
    }

    /**
     * Sets message
     *
     * @param string $message message
     *
     * @return $this
     */
    public function setMessage(string $message): static
    {
        if (is_null($message)) {
            throw new InvalidArgumentException('non-nullable message cannot be null');
        }
        $this->container['message'] = $message;

        return $this;
    }

    /**
     * Gets fix
     *
     * @return string
     */
    public function getFix(): string
    {
        return $this->container['fix'];
    }

    /**
     * Sets fix
     *
     * @param string $fix fix
     *
     * @return $this
     */
    public function setFix(string $fix): static
    {
        if (is_null($fix)) {
            throw new InvalidArgumentException('non-nullable fix cannot be null');
        }
        $this->container['fix'] = $fix;

        return $this;
    }

    /**
     * Gets billing_url
     *
     * @return string
     */
    public function getBillingUrl(): string
    {
        return $this->container['billing_url'];
    }

    /**
     * Sets billing_url
     *
     * @param string $billing_url billing_url
     *
     * @return $this
     */
    public function setBillingUrl(string $billing_url): static
    {
        if (is_null($billing_url)) {
            throw new InvalidArgumentException('non-nullable billing_url cannot be null');
        }
        $this->container['billing_url'] = $billing_url;

        return $this;
    }

    /**
     * Gets starter_listings
     *
     * @return int|null
     */
    public function getStarterListings(): ?int
    {
        return $this->container['starter_listings'];
    }

    /**
     * Sets starter_listings
     *
     * @param int|null $starter_listings On a free plan: the listings Starter checkout bills today, the active ones across the plan's workspaces. Held-back listings are not included: upgrading does not switch them on.
     *
     * @return $this
     */
    public function setStarterListings(?int $starter_listings): static
    {
        if (is_null($starter_listings)) {
            throw new InvalidArgumentException('non-nullable starter_listings cannot be null');
        }
        $this->container['starter_listings'] = $starter_listings;

        return $this;
    }

    /**
     * Gets starter_monthly_price
     *
     * @return float|null
     */
    public function getStarterMonthlyPrice(): ?float
    {
        return $this->container['starter_monthly_price'];
    }

    /**
     * Sets starter_monthly_price
     *
     * @param float|null $starter_monthly_price Starter's monthly price in USD for `starterListings` — exactly what checkout charges. Each listing switched on afterwards adds Starter's per-listing price ($5 a month from the 11th to the 100th). Present up to 100 connected listings; above that the message says how to ask for a plan.
     *
     * @return $this
     */
    public function setStarterMonthlyPrice(?float $starter_monthly_price): static
    {
        if (is_null($starter_monthly_price)) {
            throw new InvalidArgumentException('non-nullable starter_monthly_price cannot be null');
        }
        $this->container['starter_monthly_price'] = $starter_monthly_price;

        return $this;
    }

    /**
     * Gets checkout_url
     *
     * @return string|null
     */
    public function getCheckoutUrl(): ?string
    {
        return $this->container['checkout_url'];
    }

    /**
     * Sets checkout_url
     *
     * @param string|null $checkout_url Opens Starter checkout at `starterMonthlyPrice`. Present up to 100 listings.
     *
     * @return $this
     */
    public function setCheckoutUrl(?string $checkout_url): static
    {
        if (is_null($checkout_url)) {
            throw new InvalidArgumentException('non-nullable checkout_url cannot be null');
        }
        $this->container['checkout_url'] = $checkout_url;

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


