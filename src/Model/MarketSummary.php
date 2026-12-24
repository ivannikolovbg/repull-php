<?php
/**
 * MarketSummary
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
 * MarketSummary Class Doc Comment
 *
 * @description Per-city KPIs combining the customer&#39;s own listings with Atlas comp aggregates.
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class MarketSummary implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'MarketSummary';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'city' => 'string',
        'my_listings' => 'int',
        'total_listings' => 'int',
        'market_share_pct' => 'int',
        'my_avg_adr' => 'float',
        'market_avg_adr' => 'float',
        'price_diff_pct' => 'int',
        'my_avg_rating' => 'float',
        'market_avg_rating' => 'float',
        'my_occupancy_pct' => 'float',
        'market_occupancy_pct' => 'float',
        'property_types' => 'int'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'city' => null,
        'my_listings' => null,
        'total_listings' => null,
        'market_share_pct' => null,
        'my_avg_adr' => null,
        'market_avg_adr' => null,
        'price_diff_pct' => null,
        'my_avg_rating' => null,
        'market_avg_rating' => null,
        'my_occupancy_pct' => null,
        'market_occupancy_pct' => null,
        'property_types' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'city' => false,
        'my_listings' => false,
        'total_listings' => false,
        'market_share_pct' => true,
        'my_avg_adr' => true,
        'market_avg_adr' => true,
        'price_diff_pct' => true,
        'my_avg_rating' => true,
        'market_avg_rating' => true,
        'my_occupancy_pct' => true,
        'market_occupancy_pct' => true,
        'property_types' => false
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
        'city' => 'city',
        'my_listings' => 'myListings',
        'total_listings' => 'totalListings',
        'market_share_pct' => 'marketSharePct',
        'my_avg_adr' => 'myAvgAdr',
        'market_avg_adr' => 'marketAvgAdr',
        'price_diff_pct' => 'priceDiffPct',
        'my_avg_rating' => 'myAvgRating',
        'market_avg_rating' => 'marketAvgRating',
        'my_occupancy_pct' => 'myOccupancyPct',
        'market_occupancy_pct' => 'marketOccupancyPct',
        'property_types' => 'propertyTypes'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'city' => 'setCity',
        'my_listings' => 'setMyListings',
        'total_listings' => 'setTotalListings',
        'market_share_pct' => 'setMarketSharePct',
        'my_avg_adr' => 'setMyAvgAdr',
        'market_avg_adr' => 'setMarketAvgAdr',
        'price_diff_pct' => 'setPriceDiffPct',
        'my_avg_rating' => 'setMyAvgRating',
        'market_avg_rating' => 'setMarketAvgRating',
        'my_occupancy_pct' => 'setMyOccupancyPct',
        'market_occupancy_pct' => 'setMarketOccupancyPct',
        'property_types' => 'setPropertyTypes'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'city' => 'getCity',
        'my_listings' => 'getMyListings',
        'total_listings' => 'getTotalListings',
        'market_share_pct' => 'getMarketSharePct',
        'my_avg_adr' => 'getMyAvgAdr',
        'market_avg_adr' => 'getMarketAvgAdr',
        'price_diff_pct' => 'getPriceDiffPct',
        'my_avg_rating' => 'getMyAvgRating',
        'market_avg_rating' => 'getMarketAvgRating',
        'my_occupancy_pct' => 'getMyOccupancyPct',
        'market_occupancy_pct' => 'getMarketOccupancyPct',
        'property_types' => 'getPropertyTypes'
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
        $this->setIfExists('city', $data ?? [], null);
        $this->setIfExists('my_listings', $data ?? [], null);
        $this->setIfExists('total_listings', $data ?? [], null);
        $this->setIfExists('market_share_pct', $data ?? [], null);
        $this->setIfExists('my_avg_adr', $data ?? [], null);
        $this->setIfExists('market_avg_adr', $data ?? [], null);
        $this->setIfExists('price_diff_pct', $data ?? [], null);
        $this->setIfExists('my_avg_rating', $data ?? [], null);
        $this->setIfExists('market_avg_rating', $data ?? [], null);
        $this->setIfExists('my_occupancy_pct', $data ?? [], null);
        $this->setIfExists('market_occupancy_pct', $data ?? [], null);
        $this->setIfExists('property_types', $data ?? [], null);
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
     * Gets city
     *
     * @return string|null
     */
    public function getCity(): ?string
    {
        return $this->container['city'];
    }

    /**
     * Sets city
     *
     * @param string|null $city city
     *
     * @return $this
     */
    public function setCity(?string $city): static
    {
        if (is_null($city)) {
            throw new InvalidArgumentException('non-nullable city cannot be null');
        }
        $this->container['city'] = $city;

        return $this;
    }

    /**
     * Gets my_listings
     *
     * @return int|null
     */
    public function getMyListings(): ?int
    {
        return $this->container['my_listings'];
    }

    /**
     * Sets my_listings
     *
     * @param int|null $my_listings my_listings
     *
     * @return $this
     */
    public function setMyListings(?int $my_listings): static
    {
        if (is_null($my_listings)) {
            throw new InvalidArgumentException('non-nullable my_listings cannot be null');
        }
        $this->container['my_listings'] = $my_listings;

        return $this;
    }

    /**
     * Gets total_listings
     *
     * @return int|null
     */
    public function getTotalListings(): ?int
    {
        return $this->container['total_listings'];
    }

    /**
     * Sets total_listings
     *
     * @param int|null $total_listings Atlas-tracked active comps in this city.
     *
     * @return $this
     */
    public function setTotalListings(?int $total_listings): static
    {
        if (is_null($total_listings)) {
            throw new InvalidArgumentException('non-nullable total_listings cannot be null');
        }
        $this->container['total_listings'] = $total_listings;

        return $this;
    }

    /**
     * Gets market_share_pct
     *
     * @return int|null
     */
    public function getMarketSharePct(): ?int
    {
        return $this->container['market_share_pct'];
    }

    /**
     * Sets market_share_pct
     *
     * @param int|null $market_share_pct market_share_pct
     *
     * @return $this
     */
    public function setMarketSharePct(?int $market_share_pct): static
    {
        if (is_null($market_share_pct)) {
            array_push($this->openAPINullablesSetToNull, 'market_share_pct');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('market_share_pct', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['market_share_pct'] = $market_share_pct;

        return $this;
    }

    /**
     * Gets my_avg_adr
     *
     * @return float|null
     */
    public function getMyAvgAdr(): ?float
    {
        return $this->container['my_avg_adr'];
    }

    /**
     * Sets my_avg_adr
     *
     * @param float|null $my_avg_adr my_avg_adr
     *
     * @return $this
     */
    public function setMyAvgAdr(?float $my_avg_adr): static
    {
        if (is_null($my_avg_adr)) {
            array_push($this->openAPINullablesSetToNull, 'my_avg_adr');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('my_avg_adr', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['my_avg_adr'] = $my_avg_adr;

        return $this;
    }

    /**
     * Gets market_avg_adr
     *
     * @return float|null
     */
    public function getMarketAvgAdr(): ?float
    {
        return $this->container['market_avg_adr'];
    }

    /**
     * Sets market_avg_adr
     *
     * @param float|null $market_avg_adr market_avg_adr
     *
     * @return $this
     */
    public function setMarketAvgAdr(?float $market_avg_adr): static
    {
        if (is_null($market_avg_adr)) {
            array_push($this->openAPINullablesSetToNull, 'market_avg_adr');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('market_avg_adr', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['market_avg_adr'] = $market_avg_adr;

        return $this;
    }

    /**
     * Gets price_diff_pct
     *
     * @return int|null
     */
    public function getPriceDiffPct(): ?int
    {
        return $this->container['price_diff_pct'];
    }

    /**
     * Sets price_diff_pct
     *
     * @param int|null $price_diff_pct (myAvgAdr - marketAvgAdr) / marketAvgAdr * 100, rounded.
     *
     * @return $this
     */
    public function setPriceDiffPct(?int $price_diff_pct): static
    {
        if (is_null($price_diff_pct)) {
            array_push($this->openAPINullablesSetToNull, 'price_diff_pct');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('price_diff_pct', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['price_diff_pct'] = $price_diff_pct;

        return $this;
    }

    /**
     * Gets my_avg_rating
     *
     * @return float|null
     */
    public function getMyAvgRating(): ?float
    {
        return $this->container['my_avg_rating'];
    }

    /**
     * Sets my_avg_rating
     *
     * @param float|null $my_avg_rating my_avg_rating
     *
     * @return $this
     */
    public function setMyAvgRating(?float $my_avg_rating): static
    {
        if (is_null($my_avg_rating)) {
            array_push($this->openAPINullablesSetToNull, 'my_avg_rating');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('my_avg_rating', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['my_avg_rating'] = $my_avg_rating;

        return $this;
    }

    /**
     * Gets market_avg_rating
     *
     * @return float|null
     */
    public function getMarketAvgRating(): ?float
    {
        return $this->container['market_avg_rating'];
    }

    /**
     * Sets market_avg_rating
     *
     * @param float|null $market_avg_rating market_avg_rating
     *
     * @return $this
     */
    public function setMarketAvgRating(?float $market_avg_rating): static
    {
        if (is_null($market_avg_rating)) {
            array_push($this->openAPINullablesSetToNull, 'market_avg_rating');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('market_avg_rating', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['market_avg_rating'] = $market_avg_rating;

        return $this;
    }

    /**
     * Gets my_occupancy_pct
     *
     * @return float|null
     */
    public function getMyOccupancyPct(): ?float
    {
        return $this->container['my_occupancy_pct'];
    }

    /**
     * Sets my_occupancy_pct
     *
     * @param float|null $my_occupancy_pct Customer's 30-day forward occupancy %.
     *
     * @return $this
     */
    public function setMyOccupancyPct(?float $my_occupancy_pct): static
    {
        if (is_null($my_occupancy_pct)) {
            array_push($this->openAPINullablesSetToNull, 'my_occupancy_pct');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('my_occupancy_pct', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['my_occupancy_pct'] = $my_occupancy_pct;

        return $this;
    }

    /**
     * Gets market_occupancy_pct
     *
     * @return float|null
     */
    public function getMarketOccupancyPct(): ?float
    {
        return $this->container['market_occupancy_pct'];
    }

    /**
     * Sets market_occupancy_pct
     *
     * @param float|null $market_occupancy_pct market_occupancy_pct
     *
     * @return $this
     */
    public function setMarketOccupancyPct(?float $market_occupancy_pct): static
    {
        if (is_null($market_occupancy_pct)) {
            array_push($this->openAPINullablesSetToNull, 'market_occupancy_pct');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('market_occupancy_pct', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['market_occupancy_pct'] = $market_occupancy_pct;

        return $this;
    }

    /**
     * Gets property_types
     *
     * @return int|null
     */
    public function getPropertyTypes(): ?int
    {
        return $this->container['property_types'];
    }

    /**
     * Sets property_types
     *
     * @param int|null $property_types Distinct property types Atlas has seen in this city.
     *
     * @return $this
     */
    public function setPropertyTypes(?int $property_types): static
    {
        if (is_null($property_types)) {
            throw new InvalidArgumentException('non-nullable property_types cannot be null');
        }
        $this->container['property_types'] = $property_types;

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


