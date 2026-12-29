<?php
/**
 * GetAirbnbListingPricing200ResponseDataPricing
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
 * GetAirbnbListingPricing200ResponseDataPricing Class Doc Comment
 *
 * @description Repull&#39;s copy of the listing&#39;s Airbnb pricing settings; &#x60;null&#x60; when none is stored yet.
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class GetAirbnbListingPricing200ResponseDataPricing implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'get_airbnb_listing_pricing_200_response_data_pricing';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'id' => 'string',
        'listing_airbnb_id' => 'string',
        'listing_currency' => 'string',
        'default_daily_price' => 'string',
        'weekend_price' => 'string',
        'guests_included' => 'int',
        'price_per_extra_person' => 'string',
        'host_fee_percent' => 'string',
        'guest_fee_percent' => 'string',
        'standard_fees' => '\Repull\Model\GetAirbnbListingPricing200ResponseDataPricingStandardFeesInner[]',
        'pass_through_taxes' => 'array<string,mixed>[]',
        'pass_through_taxes_collection_type' => 'string',
        'default_pass_through_taxes_collection_type' => 'string',
        'allowed_pass_through_taxes_collection_types' => 'string[]',
        'default_pricing_rules' => '\Repull\Model\GetAirbnbListingPricing200ResponseDataPricingDefaultPricingRulesInner[]',
        'airbnb_collected_taxes' => 'array<string,mixed>[]',
        'created_at' => '\DateTime',
        'updated_at' => '\DateTime'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'id' => null,
        'listing_airbnb_id' => null,
        'listing_currency' => null,
        'default_daily_price' => null,
        'weekend_price' => null,
        'guests_included' => null,
        'price_per_extra_person' => null,
        'host_fee_percent' => null,
        'guest_fee_percent' => null,
        'standard_fees' => null,
        'pass_through_taxes' => null,
        'pass_through_taxes_collection_type' => null,
        'default_pass_through_taxes_collection_type' => null,
        'allowed_pass_through_taxes_collection_types' => null,
        'default_pricing_rules' => null,
        'airbnb_collected_taxes' => null,
        'created_at' => 'date-time',
        'updated_at' => 'date-time'
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'id' => false,
        'listing_airbnb_id' => false,
        'listing_currency' => true,
        'default_daily_price' => true,
        'weekend_price' => true,
        'guests_included' => true,
        'price_per_extra_person' => true,
        'host_fee_percent' => true,
        'guest_fee_percent' => true,
        'standard_fees' => true,
        'pass_through_taxes' => true,
        'pass_through_taxes_collection_type' => true,
        'default_pass_through_taxes_collection_type' => true,
        'allowed_pass_through_taxes_collection_types' => true,
        'default_pricing_rules' => true,
        'airbnb_collected_taxes' => true,
        'created_at' => true,
        'updated_at' => true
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
        'listing_airbnb_id' => 'listingAirbnbId',
        'listing_currency' => 'listingCurrency',
        'default_daily_price' => 'defaultDailyPrice',
        'weekend_price' => 'weekendPrice',
        'guests_included' => 'guestsIncluded',
        'price_per_extra_person' => 'pricePerExtraPerson',
        'host_fee_percent' => 'hostFeePercent',
        'guest_fee_percent' => 'guestFeePercent',
        'standard_fees' => 'standardFees',
        'pass_through_taxes' => 'passThroughTaxes',
        'pass_through_taxes_collection_type' => 'passThroughTaxesCollectionType',
        'default_pass_through_taxes_collection_type' => 'defaultPassThroughTaxesCollectionType',
        'allowed_pass_through_taxes_collection_types' => 'allowedPassThroughTaxesCollectionTypes',
        'default_pricing_rules' => 'defaultPricingRules',
        'airbnb_collected_taxes' => 'airbnbCollectedTaxes',
        'created_at' => 'createdAt',
        'updated_at' => 'updatedAt'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'id' => 'setId',
        'listing_airbnb_id' => 'setListingAirbnbId',
        'listing_currency' => 'setListingCurrency',
        'default_daily_price' => 'setDefaultDailyPrice',
        'weekend_price' => 'setWeekendPrice',
        'guests_included' => 'setGuestsIncluded',
        'price_per_extra_person' => 'setPricePerExtraPerson',
        'host_fee_percent' => 'setHostFeePercent',
        'guest_fee_percent' => 'setGuestFeePercent',
        'standard_fees' => 'setStandardFees',
        'pass_through_taxes' => 'setPassThroughTaxes',
        'pass_through_taxes_collection_type' => 'setPassThroughTaxesCollectionType',
        'default_pass_through_taxes_collection_type' => 'setDefaultPassThroughTaxesCollectionType',
        'allowed_pass_through_taxes_collection_types' => 'setAllowedPassThroughTaxesCollectionTypes',
        'default_pricing_rules' => 'setDefaultPricingRules',
        'airbnb_collected_taxes' => 'setAirbnbCollectedTaxes',
        'created_at' => 'setCreatedAt',
        'updated_at' => 'setUpdatedAt'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'id' => 'getId',
        'listing_airbnb_id' => 'getListingAirbnbId',
        'listing_currency' => 'getListingCurrency',
        'default_daily_price' => 'getDefaultDailyPrice',
        'weekend_price' => 'getWeekendPrice',
        'guests_included' => 'getGuestsIncluded',
        'price_per_extra_person' => 'getPricePerExtraPerson',
        'host_fee_percent' => 'getHostFeePercent',
        'guest_fee_percent' => 'getGuestFeePercent',
        'standard_fees' => 'getStandardFees',
        'pass_through_taxes' => 'getPassThroughTaxes',
        'pass_through_taxes_collection_type' => 'getPassThroughTaxesCollectionType',
        'default_pass_through_taxes_collection_type' => 'getDefaultPassThroughTaxesCollectionType',
        'allowed_pass_through_taxes_collection_types' => 'getAllowedPassThroughTaxesCollectionTypes',
        'default_pricing_rules' => 'getDefaultPricingRules',
        'airbnb_collected_taxes' => 'getAirbnbCollectedTaxes',
        'created_at' => 'getCreatedAt',
        'updated_at' => 'getUpdatedAt'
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
        $this->setIfExists('id', $data ?? [], null);
        $this->setIfExists('listing_airbnb_id', $data ?? [], null);
        $this->setIfExists('listing_currency', $data ?? [], null);
        $this->setIfExists('default_daily_price', $data ?? [], null);
        $this->setIfExists('weekend_price', $data ?? [], null);
        $this->setIfExists('guests_included', $data ?? [], null);
        $this->setIfExists('price_per_extra_person', $data ?? [], null);
        $this->setIfExists('host_fee_percent', $data ?? [], null);
        $this->setIfExists('guest_fee_percent', $data ?? [], null);
        $this->setIfExists('standard_fees', $data ?? [], null);
        $this->setIfExists('pass_through_taxes', $data ?? [], null);
        $this->setIfExists('pass_through_taxes_collection_type', $data ?? [], null);
        $this->setIfExists('default_pass_through_taxes_collection_type', $data ?? [], null);
        $this->setIfExists('allowed_pass_through_taxes_collection_types', $data ?? [], null);
        $this->setIfExists('default_pricing_rules', $data ?? [], null);
        $this->setIfExists('airbnb_collected_taxes', $data ?? [], null);
        $this->setIfExists('created_at', $data ?? [], null);
        $this->setIfExists('updated_at', $data ?? [], null);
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
     * Gets listing_airbnb_id
     *
     * @return string|null
     */
    public function getListingAirbnbId(): ?string
    {
        return $this->container['listing_airbnb_id'];
    }

    /**
     * Sets listing_airbnb_id
     *
     * @param string|null $listing_airbnb_id The Airbnb listing id.
     *
     * @return $this
     */
    public function setListingAirbnbId(?string $listing_airbnb_id): static
    {
        if (is_null($listing_airbnb_id)) {
            throw new InvalidArgumentException('non-nullable listing_airbnb_id cannot be null');
        }
        $this->container['listing_airbnb_id'] = $listing_airbnb_id;

        return $this;
    }

    /**
     * Gets listing_currency
     *
     * @return string|null
     */
    public function getListingCurrency(): ?string
    {
        return $this->container['listing_currency'];
    }

    /**
     * Sets listing_currency
     *
     * @param string|null $listing_currency listing_currency
     *
     * @return $this
     */
    public function setListingCurrency(?string $listing_currency): static
    {
        if (is_null($listing_currency)) {
            array_push($this->openAPINullablesSetToNull, 'listing_currency');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('listing_currency', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['listing_currency'] = $listing_currency;

        return $this;
    }

    /**
     * Gets default_daily_price
     *
     * @return string|null
     */
    public function getDefaultDailyPrice(): ?string
    {
        return $this->container['default_daily_price'];
    }

    /**
     * Sets default_daily_price
     *
     * @param string|null $default_daily_price Decimal string, plain currency units.
     *
     * @return $this
     */
    public function setDefaultDailyPrice(?string $default_daily_price): static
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
     * @return string|null
     */
    public function getWeekendPrice(): ?string
    {
        return $this->container['weekend_price'];
    }

    /**
     * Sets weekend_price
     *
     * @param string|null $weekend_price Decimal string, plain currency units.
     *
     * @return $this
     */
    public function setWeekendPrice(?string $weekend_price): static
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
     * @param int|null $guests_included guests_included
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
     * Gets price_per_extra_person
     *
     * @return string|null
     */
    public function getPricePerExtraPerson(): ?string
    {
        return $this->container['price_per_extra_person'];
    }

    /**
     * Sets price_per_extra_person
     *
     * @param string|null $price_per_extra_person Decimal string, plain currency units.
     *
     * @return $this
     */
    public function setPricePerExtraPerson(?string $price_per_extra_person): static
    {
        if (is_null($price_per_extra_person)) {
            array_push($this->openAPINullablesSetToNull, 'price_per_extra_person');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('price_per_extra_person', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['price_per_extra_person'] = $price_per_extra_person;

        return $this;
    }

    /**
     * Gets host_fee_percent
     *
     * @return string|null
     */
    public function getHostFeePercent(): ?string
    {
        return $this->container['host_fee_percent'];
    }

    /**
     * Sets host_fee_percent
     *
     * @param string|null $host_fee_percent Airbnb host service fee as a fraction (0.16 = 16%).
     *
     * @return $this
     */
    public function setHostFeePercent(?string $host_fee_percent): static
    {
        if (is_null($host_fee_percent)) {
            array_push($this->openAPINullablesSetToNull, 'host_fee_percent');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('host_fee_percent', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['host_fee_percent'] = $host_fee_percent;

        return $this;
    }

    /**
     * Gets guest_fee_percent
     *
     * @return string|null
     */
    public function getGuestFeePercent(): ?string
    {
        return $this->container['guest_fee_percent'];
    }

    /**
     * Sets guest_fee_percent
     *
     * @param string|null $guest_fee_percent guest_fee_percent
     *
     * @return $this
     */
    public function setGuestFeePercent(?string $guest_fee_percent): static
    {
        if (is_null($guest_fee_percent)) {
            array_push($this->openAPINullablesSetToNull, 'guest_fee_percent');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('guest_fee_percent', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['guest_fee_percent'] = $guest_fee_percent;

        return $this;
    }

    /**
     * Gets standard_fees
     *
     * @return \Repull\Model\GetAirbnbListingPricing200ResponseDataPricingStandardFeesInner[]|null
     */
    public function getStandardFees(): ?array
    {
        return $this->container['standard_fees'];
    }

    /**
     * Sets standard_fees
     *
     * @param \Repull\Model\GetAirbnbListingPricing200ResponseDataPricingStandardFeesInner[]|null $standard_fees Same list as `fees`.
     *
     * @return $this
     */
    public function setStandardFees(?array $standard_fees): static
    {
        if (is_null($standard_fees)) {
            array_push($this->openAPINullablesSetToNull, 'standard_fees');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('standard_fees', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['standard_fees'] = $standard_fees;

        return $this;
    }

    /**
     * Gets pass_through_taxes
     *
     * @return array<string,mixed>[]|null
     */
    public function getPassThroughTaxes(): ?array
    {
        return $this->container['pass_through_taxes'];
    }

    /**
     * Sets pass_through_taxes
     *
     * @param array<string,mixed>[]|null $pass_through_taxes pass_through_taxes
     *
     * @return $this
     */
    public function setPassThroughTaxes(?array $pass_through_taxes): static
    {
        if (is_null($pass_through_taxes)) {
            array_push($this->openAPINullablesSetToNull, 'pass_through_taxes');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('pass_through_taxes', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['pass_through_taxes'] = $pass_through_taxes;

        return $this;
    }

    /**
     * Gets pass_through_taxes_collection_type
     *
     * @return string|null
     */
    public function getPassThroughTaxesCollectionType(): ?string
    {
        return $this->container['pass_through_taxes_collection_type'];
    }

    /**
     * Sets pass_through_taxes_collection_type
     *
     * @param string|null $pass_through_taxes_collection_type pass_through_taxes_collection_type
     *
     * @return $this
     */
    public function setPassThroughTaxesCollectionType(?string $pass_through_taxes_collection_type): static
    {
        if (is_null($pass_through_taxes_collection_type)) {
            array_push($this->openAPINullablesSetToNull, 'pass_through_taxes_collection_type');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('pass_through_taxes_collection_type', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['pass_through_taxes_collection_type'] = $pass_through_taxes_collection_type;

        return $this;
    }

    /**
     * Gets default_pass_through_taxes_collection_type
     *
     * @return string|null
     */
    public function getDefaultPassThroughTaxesCollectionType(): ?string
    {
        return $this->container['default_pass_through_taxes_collection_type'];
    }

    /**
     * Sets default_pass_through_taxes_collection_type
     *
     * @param string|null $default_pass_through_taxes_collection_type default_pass_through_taxes_collection_type
     *
     * @return $this
     */
    public function setDefaultPassThroughTaxesCollectionType(?string $default_pass_through_taxes_collection_type): static
    {
        if (is_null($default_pass_through_taxes_collection_type)) {
            array_push($this->openAPINullablesSetToNull, 'default_pass_through_taxes_collection_type');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('default_pass_through_taxes_collection_type', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['default_pass_through_taxes_collection_type'] = $default_pass_through_taxes_collection_type;

        return $this;
    }

    /**
     * Gets allowed_pass_through_taxes_collection_types
     *
     * @return string[]|null
     */
    public function getAllowedPassThroughTaxesCollectionTypes(): ?array
    {
        return $this->container['allowed_pass_through_taxes_collection_types'];
    }

    /**
     * Sets allowed_pass_through_taxes_collection_types
     *
     * @param string[]|null $allowed_pass_through_taxes_collection_types allowed_pass_through_taxes_collection_types
     *
     * @return $this
     */
    public function setAllowedPassThroughTaxesCollectionTypes(?array $allowed_pass_through_taxes_collection_types): static
    {
        if (is_null($allowed_pass_through_taxes_collection_types)) {
            array_push($this->openAPINullablesSetToNull, 'allowed_pass_through_taxes_collection_types');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('allowed_pass_through_taxes_collection_types', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['allowed_pass_through_taxes_collection_types'] = $allowed_pass_through_taxes_collection_types;

        return $this;
    }

    /**
     * Gets default_pricing_rules
     *
     * @return \Repull\Model\GetAirbnbListingPricing200ResponseDataPricingDefaultPricingRulesInner[]|null
     */
    public function getDefaultPricingRules(): ?array
    {
        return $this->container['default_pricing_rules'];
    }

    /**
     * Sets default_pricing_rules
     *
     * @param \Repull\Model\GetAirbnbListingPricing200ResponseDataPricingDefaultPricingRulesInner[]|null $default_pricing_rules default_pricing_rules
     *
     * @return $this
     */
    public function setDefaultPricingRules(?array $default_pricing_rules): static
    {
        if (is_null($default_pricing_rules)) {
            array_push($this->openAPINullablesSetToNull, 'default_pricing_rules');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('default_pricing_rules', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['default_pricing_rules'] = $default_pricing_rules;

        return $this;
    }

    /**
     * Gets airbnb_collected_taxes
     *
     * @return array<string,mixed>[]|null
     */
    public function getAirbnbCollectedTaxes(): ?array
    {
        return $this->container['airbnb_collected_taxes'];
    }

    /**
     * Sets airbnb_collected_taxes
     *
     * @param array<string,mixed>[]|null $airbnb_collected_taxes airbnb_collected_taxes
     *
     * @return $this
     */
    public function setAirbnbCollectedTaxes(?array $airbnb_collected_taxes): static
    {
        if (is_null($airbnb_collected_taxes)) {
            array_push($this->openAPINullablesSetToNull, 'airbnb_collected_taxes');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('airbnb_collected_taxes', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['airbnb_collected_taxes'] = $airbnb_collected_taxes;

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
            array_push($this->openAPINullablesSetToNull, 'created_at');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('created_at', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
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


