<?php
/**
 * TransactionBookingPaymentsApi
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
 * TransactionBookingPaymentsApi Class Doc Comment
 *
 * @description Booking.com only: the booking&#39;s payout and price breakdown as Booking.com&#39;s Payments API reports it (read when Booking.com notifies a payout change). Null on other channels and for bookings not read yet. Money is in &#x60;currency&#x60;.
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class TransactionBookingPaymentsApi implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'Transaction_bookingPaymentsApi';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'source' => 'string',
        'payment_tags' => 'string[]',
        'payout_type' => 'string',
        'payout_status' => 'string',
        'currency' => 'string',
        'gross_amount' => 'float',
        'commission' => 'float',
        'payment_charge' => 'float',
        'vat' => 'float',
        'vat_on_fees' => 'float',
        'taxes' => 'float',
        'net_amount' => 'float',
        'amount_to_collect_at_property' => 'float',
        'bank_transfer' => '\Repull\Model\TransactionBookingPaymentsApiBankTransfer',
        'charges' => '\Repull\Model\TransactionBookingPaymentsApiChargesInner[]',
        'fetched_at' => '\DateTime'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'source' => null,
        'payment_tags' => null,
        'payout_type' => null,
        'payout_status' => null,
        'currency' => null,
        'gross_amount' => null,
        'commission' => null,
        'payment_charge' => null,
        'vat' => null,
        'vat_on_fees' => null,
        'taxes' => null,
        'net_amount' => null,
        'amount_to_collect_at_property' => null,
        'bank_transfer' => null,
        'charges' => null,
        'fetched_at' => 'date-time'
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'source' => false,
        'payment_tags' => false,
        'payout_type' => true,
        'payout_status' => true,
        'currency' => true,
        'gross_amount' => true,
        'commission' => true,
        'payment_charge' => true,
        'vat' => true,
        'vat_on_fees' => true,
        'taxes' => true,
        'net_amount' => true,
        'amount_to_collect_at_property' => true,
        'bank_transfer' => true,
        'charges' => false,
        'fetched_at' => true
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
        'source' => 'source',
        'payment_tags' => 'paymentTags',
        'payout_type' => 'payoutType',
        'payout_status' => 'payoutStatus',
        'currency' => 'currency',
        'gross_amount' => 'grossAmount',
        'commission' => 'commission',
        'payment_charge' => 'paymentCharge',
        'vat' => 'vat',
        'vat_on_fees' => 'vatOnFees',
        'taxes' => 'taxes',
        'net_amount' => 'netAmount',
        'amount_to_collect_at_property' => 'amountToCollectAtProperty',
        'bank_transfer' => 'bankTransfer',
        'charges' => 'charges',
        'fetched_at' => 'fetchedAt'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'source' => 'setSource',
        'payment_tags' => 'setPaymentTags',
        'payout_type' => 'setPayoutType',
        'payout_status' => 'setPayoutStatus',
        'currency' => 'setCurrency',
        'gross_amount' => 'setGrossAmount',
        'commission' => 'setCommission',
        'payment_charge' => 'setPaymentCharge',
        'vat' => 'setVat',
        'vat_on_fees' => 'setVatOnFees',
        'taxes' => 'setTaxes',
        'net_amount' => 'setNetAmount',
        'amount_to_collect_at_property' => 'setAmountToCollectAtProperty',
        'bank_transfer' => 'setBankTransfer',
        'charges' => 'setCharges',
        'fetched_at' => 'setFetchedAt'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'source' => 'getSource',
        'payment_tags' => 'getPaymentTags',
        'payout_type' => 'getPayoutType',
        'payout_status' => 'getPayoutStatus',
        'currency' => 'getCurrency',
        'gross_amount' => 'getGrossAmount',
        'commission' => 'getCommission',
        'payment_charge' => 'getPaymentCharge',
        'vat' => 'getVat',
        'vat_on_fees' => 'getVatOnFees',
        'taxes' => 'getTaxes',
        'net_amount' => 'getNetAmount',
        'amount_to_collect_at_property' => 'getAmountToCollectAtProperty',
        'bank_transfer' => 'getBankTransfer',
        'charges' => 'getCharges',
        'fetched_at' => 'getFetchedAt'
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

    public const SOURCE_PAYMENTS_API = 'payments_api';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getSourceAllowableValues()
    {
        return [
            self::SOURCE_PAYMENTS_API,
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
        $this->setIfExists('source', $data ?? [], null);
        $this->setIfExists('payment_tags', $data ?? [], null);
        $this->setIfExists('payout_type', $data ?? [], null);
        $this->setIfExists('payout_status', $data ?? [], null);
        $this->setIfExists('currency', $data ?? [], null);
        $this->setIfExists('gross_amount', $data ?? [], null);
        $this->setIfExists('commission', $data ?? [], null);
        $this->setIfExists('payment_charge', $data ?? [], null);
        $this->setIfExists('vat', $data ?? [], null);
        $this->setIfExists('vat_on_fees', $data ?? [], null);
        $this->setIfExists('taxes', $data ?? [], null);
        $this->setIfExists('net_amount', $data ?? [], null);
        $this->setIfExists('amount_to_collect_at_property', $data ?? [], null);
        $this->setIfExists('bank_transfer', $data ?? [], null);
        $this->setIfExists('charges', $data ?? [], null);
        $this->setIfExists('fetched_at', $data ?? [], null);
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

        $allowedValues = self::getSourceAllowableValues();
        if (!is_null($this->container['source']) && !in_array($this->container['source'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'source', must be one of '%s'",
                $this->container['source'],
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
     * Gets source
     *
     * @return string|null
     */
    public function getSource(): ?string
    {
        return $this->container['source'];
    }

    /**
     * Sets source
     *
     * @param string|null $source source
     *
     * @return $this
     */
    public function setSource(?string $source): static
    {
        if (is_null($source)) {
            throw new InvalidArgumentException('non-nullable source cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['source'] = $source;

        return $this;
    }

    /**
     * Gets payment_tags
     *
     * @return string[]|null
     */
    public function getPaymentTags(): ?array
    {
        return $this->container['payment_tags'];
    }

    /**
     * Sets payment_tags
     *
     * @param string[]|null $payment_tags `PAYMENTS_BY_BOOKING`, `PAYMENT_AT_PROPERTY` or `SMART_PAYMENT_AT_PROPERTY`.
     *
     * @return $this
     */
    public function setPaymentTags(?array $payment_tags): static
    {
        if (is_null($payment_tags)) {
            throw new InvalidArgumentException('non-nullable payment_tags cannot be null');
        }
        $this->container['payment_tags'] = $payment_tags;

        return $this;
    }

    /**
     * Gets payout_type
     *
     * @return string|null
     */
    public function getPayoutType(): ?string
    {
        return $this->container['payout_type'];
    }

    /**
     * Sets payout_type
     *
     * @param string|null $payout_type `GROSS`, `NET` or `UNKNOWN`; null when the property collects the payment.
     *
     * @return $this
     */
    public function setPayoutType(?string $payout_type): static
    {
        if (is_null($payout_type)) {
            array_push($this->openAPINullablesSetToNull, 'payout_type');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('payout_type', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['payout_type'] = $payout_type;

        return $this;
    }

    /**
     * Gets payout_status
     *
     * @return string|null
     */
    public function getPayoutStatus(): ?string
    {
        return $this->container['payout_status'];
    }

    /**
     * Sets payout_status
     *
     * @param string|null $payout_status `PENDING`, `PAID`, `CANCELLED` or `UNKNOWN`.
     *
     * @return $this
     */
    public function setPayoutStatus(?string $payout_status): static
    {
        if (is_null($payout_status)) {
            array_push($this->openAPINullablesSetToNull, 'payout_status');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('payout_status', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['payout_status'] = $payout_status;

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
     * @param float|null $gross_amount What the guest paid Booking.com.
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
     * Gets commission
     *
     * @return float|null
     */
    public function getCommission(): ?float
    {
        return $this->container['commission'];
    }

    /**
     * Sets commission
     *
     * @param float|null $commission commission
     *
     * @return $this
     */
    public function setCommission(?float $commission): static
    {
        if (is_null($commission)) {
            array_push($this->openAPINullablesSetToNull, 'commission');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('commission', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['commission'] = $commission;

        return $this;
    }

    /**
     * Gets payment_charge
     *
     * @return float|null
     */
    public function getPaymentCharge(): ?float
    {
        return $this->container['payment_charge'];
    }

    /**
     * Sets payment_charge
     *
     * @param float|null $payment_charge Payments service charge.
     *
     * @return $this
     */
    public function setPaymentCharge(?float $payment_charge): static
    {
        if (is_null($payment_charge)) {
            array_push($this->openAPINullablesSetToNull, 'payment_charge');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('payment_charge', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['payment_charge'] = $payment_charge;

        return $this;
    }

    /**
     * Gets vat
     *
     * @return float|null
     */
    public function getVat(): ?float
    {
        return $this->container['vat'];
    }

    /**
     * Sets vat
     *
     * @param float|null $vat vat
     *
     * @return $this
     */
    public function setVat(?float $vat): static
    {
        if (is_null($vat)) {
            array_push($this->openAPINullablesSetToNull, 'vat');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('vat', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['vat'] = $vat;

        return $this;
    }

    /**
     * Gets vat_on_fees
     *
     * @return float|null
     */
    public function getVatOnFees(): ?float
    {
        return $this->container['vat_on_fees'];
    }

    /**
     * Sets vat_on_fees
     *
     * @param float|null $vat_on_fees VAT on commission and on the payment charge.
     *
     * @return $this
     */
    public function setVatOnFees(?float $vat_on_fees): static
    {
        if (is_null($vat_on_fees)) {
            array_push($this->openAPINullablesSetToNull, 'vat_on_fees');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('vat_on_fees', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['vat_on_fees'] = $vat_on_fees;

        return $this;
    }

    /**
     * Gets taxes
     *
     * @return float|null
     */
    public function getTaxes(): ?float
    {
        return $this->container['taxes'];
    }

    /**
     * Sets taxes
     *
     * @param float|null $taxes City tax, withheld and other taxes.
     *
     * @return $this
     */
    public function setTaxes(?float $taxes): static
    {
        if (is_null($taxes)) {
            array_push($this->openAPINullablesSetToNull, 'taxes');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('taxes', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['taxes'] = $taxes;

        return $this;
    }

    /**
     * Gets net_amount
     *
     * @return float|null
     */
    public function getNetAmount(): ?float
    {
        return $this->container['net_amount'];
    }

    /**
     * Sets net_amount
     *
     * @param float|null $net_amount Estimated payout to the property.
     *
     * @return $this
     */
    public function setNetAmount(?float $net_amount): static
    {
        if (is_null($net_amount)) {
            array_push($this->openAPINullablesSetToNull, 'net_amount');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('net_amount', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['net_amount'] = $net_amount;

        return $this;
    }

    /**
     * Gets amount_to_collect_at_property
     *
     * @return float|null
     */
    public function getAmountToCollectAtProperty(): ?float
    {
        return $this->container['amount_to_collect_at_property'];
    }

    /**
     * Sets amount_to_collect_at_property
     *
     * @param float|null $amount_to_collect_at_property Estimated amount the property collects itself (e.g. city tax, or the whole stay when the property collects the payment).
     *
     * @return $this
     */
    public function setAmountToCollectAtProperty(?float $amount_to_collect_at_property): static
    {
        if (is_null($amount_to_collect_at_property)) {
            array_push($this->openAPINullablesSetToNull, 'amount_to_collect_at_property');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('amount_to_collect_at_property', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['amount_to_collect_at_property'] = $amount_to_collect_at_property;

        return $this;
    }

    /**
     * Gets bank_transfer
     *
     * @return \Repull\Model\TransactionBookingPaymentsApiBankTransfer|null
     */
    public function getBankTransfer(): ?\Repull\Model\TransactionBookingPaymentsApiBankTransfer
    {
        return $this->container['bank_transfer'];
    }

    /**
     * Sets bank_transfer
     *
     * @param \Repull\Model\TransactionBookingPaymentsApiBankTransfer|null $bank_transfer bank_transfer
     *
     * @return $this
     */
    public function setBankTransfer(?\Repull\Model\TransactionBookingPaymentsApiBankTransfer $bank_transfer): static
    {
        if (is_null($bank_transfer)) {
            array_push($this->openAPINullablesSetToNull, 'bank_transfer');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('bank_transfer', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['bank_transfer'] = $bank_transfer;

        return $this;
    }

    /**
     * Gets charges
     *
     * @return \Repull\Model\TransactionBookingPaymentsApiChargesInner[]|null
     */
    public function getCharges(): ?array
    {
        return $this->container['charges'];
    }

    /**
     * Sets charges
     *
     * @param \Repull\Model\TransactionBookingPaymentsApiChargesInner[]|null $charges Per-room price lines as Booking.com reports them.
     *
     * @return $this
     */
    public function setCharges(?array $charges): static
    {
        if (is_null($charges)) {
            throw new InvalidArgumentException('non-nullable charges cannot be null');
        }
        $this->container['charges'] = $charges;

        return $this;
    }

    /**
     * Gets fetched_at
     *
     * @return \DateTime|null
     */
    public function getFetchedAt(): ?\DateTime
    {
        return $this->container['fetched_at'];
    }

    /**
     * Sets fetched_at
     *
     * @param \DateTime|null $fetched_at fetched_at
     *
     * @return $this
     */
    public function setFetchedAt(?\DateTime $fetched_at): static
    {
        if (is_null($fetched_at)) {
            array_push($this->openAPINullablesSetToNull, 'fetched_at');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('fetched_at', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['fetched_at'] = $fetched_at;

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


