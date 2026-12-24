<?php
/**
 * CreateVrboAlterationRequest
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
 * CreateVrboAlterationRequest Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class CreateVrboAlterationRequest implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'createVrboAlteration_request';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'confirmation_code' => 'string',
        'check_in' => '\DateTime',
        'check_out' => '\DateTime',
        'check_in_time' => 'string',
        'check_out_time' => 'string',
        'number_of_adults' => 'int',
        'number_of_children' => 'int',
        'pets' => 'bool',
        'rent_amount' => 'float',
        'keep_original_price' => 'bool',
        'payment_due_date' => '\DateTime',
        'preview' => 'bool'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'confirmation_code' => null,
        'check_in' => 'date',
        'check_out' => 'date',
        'check_in_time' => null,
        'check_out_time' => null,
        'number_of_adults' => null,
        'number_of_children' => null,
        'pets' => null,
        'rent_amount' => null,
        'keep_original_price' => null,
        'payment_due_date' => 'date',
        'preview' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'confirmation_code' => false,
        'check_in' => false,
        'check_out' => false,
        'check_in_time' => false,
        'check_out_time' => false,
        'number_of_adults' => false,
        'number_of_children' => false,
        'pets' => false,
        'rent_amount' => false,
        'keep_original_price' => false,
        'payment_due_date' => false,
        'preview' => false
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
        'confirmation_code' => 'confirmation_code',
        'check_in' => 'check_in',
        'check_out' => 'check_out',
        'check_in_time' => 'check_in_time',
        'check_out_time' => 'check_out_time',
        'number_of_adults' => 'number_of_adults',
        'number_of_children' => 'number_of_children',
        'pets' => 'pets',
        'rent_amount' => 'rent_amount',
        'keep_original_price' => 'keep_original_price',
        'payment_due_date' => 'payment_due_date',
        'preview' => 'preview'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'confirmation_code' => 'setConfirmationCode',
        'check_in' => 'setCheckIn',
        'check_out' => 'setCheckOut',
        'check_in_time' => 'setCheckInTime',
        'check_out_time' => 'setCheckOutTime',
        'number_of_adults' => 'setNumberOfAdults',
        'number_of_children' => 'setNumberOfChildren',
        'pets' => 'setPets',
        'rent_amount' => 'setRentAmount',
        'keep_original_price' => 'setKeepOriginalPrice',
        'payment_due_date' => 'setPaymentDueDate',
        'preview' => 'setPreview'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'confirmation_code' => 'getConfirmationCode',
        'check_in' => 'getCheckIn',
        'check_out' => 'getCheckOut',
        'check_in_time' => 'getCheckInTime',
        'check_out_time' => 'getCheckOutTime',
        'number_of_adults' => 'getNumberOfAdults',
        'number_of_children' => 'getNumberOfChildren',
        'pets' => 'getPets',
        'rent_amount' => 'getRentAmount',
        'keep_original_price' => 'getKeepOriginalPrice',
        'payment_due_date' => 'getPaymentDueDate',
        'preview' => 'getPreview'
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
        $this->setIfExists('confirmation_code', $data ?? [], null);
        $this->setIfExists('check_in', $data ?? [], null);
        $this->setIfExists('check_out', $data ?? [], null);
        $this->setIfExists('check_in_time', $data ?? [], null);
        $this->setIfExists('check_out_time', $data ?? [], null);
        $this->setIfExists('number_of_adults', $data ?? [], null);
        $this->setIfExists('number_of_children', $data ?? [], null);
        $this->setIfExists('pets', $data ?? [], null);
        $this->setIfExists('rent_amount', $data ?? [], null);
        $this->setIfExists('keep_original_price', $data ?? [], null);
        $this->setIfExists('payment_due_date', $data ?? [], null);
        $this->setIfExists('preview', $data ?? [], null);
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

        if ($this->container['confirmation_code'] === null) {
            $invalidProperties[] = "'confirmation_code' can't be null";
        }
        if (!is_null($this->container['number_of_adults']) && ($this->container['number_of_adults'] < 1)) {
            $invalidProperties[] = "invalid value for 'number_of_adults', must be bigger than or equal to 1.";
        }

        if (!is_null($this->container['number_of_children']) && ($this->container['number_of_children'] < 0)) {
            $invalidProperties[] = "invalid value for 'number_of_children', must be bigger than or equal to 0.";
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
     * Gets confirmation_code
     *
     * @return string
     */
    public function getConfirmationCode(): string
    {
        return $this->container['confirmation_code'];
    }

    /**
     * Sets confirmation_code
     *
     * @param string $confirmation_code confirmation_code
     *
     * @return $this
     */
    public function setConfirmationCode(string $confirmation_code): static
    {
        if (is_null($confirmation_code)) {
            throw new InvalidArgumentException('non-nullable confirmation_code cannot be null');
        }
        $this->container['confirmation_code'] = $confirmation_code;

        return $this;
    }

    /**
     * Gets check_in
     *
     * @return \DateTime|null
     */
    public function getCheckIn(): ?\DateTime
    {
        return $this->container['check_in'];
    }

    /**
     * Sets check_in
     *
     * @param \DateTime|null $check_in check_in
     *
     * @return $this
     */
    public function setCheckIn(?\DateTime $check_in): static
    {
        if (is_null($check_in)) {
            throw new InvalidArgumentException('non-nullable check_in cannot be null');
        }
        $this->container['check_in'] = $check_in;

        return $this;
    }

    /**
     * Gets check_out
     *
     * @return \DateTime|null
     */
    public function getCheckOut(): ?\DateTime
    {
        return $this->container['check_out'];
    }

    /**
     * Sets check_out
     *
     * @param \DateTime|null $check_out check_out
     *
     * @return $this
     */
    public function setCheckOut(?\DateTime $check_out): static
    {
        if (is_null($check_out)) {
            throw new InvalidArgumentException('non-nullable check_out cannot be null');
        }
        $this->container['check_out'] = $check_out;

        return $this;
    }

    /**
     * Gets check_in_time
     *
     * @return string|null
     */
    public function getCheckInTime(): ?string
    {
        return $this->container['check_in_time'];
    }

    /**
     * Sets check_in_time
     *
     * @param string|null $check_in_time check_in_time
     *
     * @return $this
     */
    public function setCheckInTime(?string $check_in_time): static
    {
        if (is_null($check_in_time)) {
            throw new InvalidArgumentException('non-nullable check_in_time cannot be null');
        }
        $this->container['check_in_time'] = $check_in_time;

        return $this;
    }

    /**
     * Gets check_out_time
     *
     * @return string|null
     */
    public function getCheckOutTime(): ?string
    {
        return $this->container['check_out_time'];
    }

    /**
     * Sets check_out_time
     *
     * @param string|null $check_out_time check_out_time
     *
     * @return $this
     */
    public function setCheckOutTime(?string $check_out_time): static
    {
        if (is_null($check_out_time)) {
            throw new InvalidArgumentException('non-nullable check_out_time cannot be null');
        }
        $this->container['check_out_time'] = $check_out_time;

        return $this;
    }

    /**
     * Gets number_of_adults
     *
     * @return int|null
     */
    public function getNumberOfAdults(): ?int
    {
        return $this->container['number_of_adults'];
    }

    /**
     * Sets number_of_adults
     *
     * @param int|null $number_of_adults number_of_adults
     *
     * @return $this
     */
    public function setNumberOfAdults(?int $number_of_adults): static
    {
        if (is_null($number_of_adults)) {
            throw new InvalidArgumentException('non-nullable number_of_adults cannot be null');
        }

        if (($number_of_adults < 1)) {
            throw new InvalidArgumentException('invalid value for $number_of_adults when calling CreateVrboAlterationRequest., must be bigger than or equal to 1.');
        }

        $this->container['number_of_adults'] = $number_of_adults;

        return $this;
    }

    /**
     * Gets number_of_children
     *
     * @return int|null
     */
    public function getNumberOfChildren(): ?int
    {
        return $this->container['number_of_children'];
    }

    /**
     * Sets number_of_children
     *
     * @param int|null $number_of_children number_of_children
     *
     * @return $this
     */
    public function setNumberOfChildren(?int $number_of_children): static
    {
        if (is_null($number_of_children)) {
            throw new InvalidArgumentException('non-nullable number_of_children cannot be null');
        }

        if (($number_of_children < 0)) {
            throw new InvalidArgumentException('invalid value for $number_of_children when calling CreateVrboAlterationRequest., must be bigger than or equal to 0.');
        }

        $this->container['number_of_children'] = $number_of_children;

        return $this;
    }

    /**
     * Gets pets
     *
     * @return bool|null
     */
    public function getPets(): ?bool
    {
        return $this->container['pets'];
    }

    /**
     * Sets pets
     *
     * @param bool|null $pets pets
     *
     * @return $this
     */
    public function setPets(?bool $pets): static
    {
        if (is_null($pets)) {
            throw new InvalidArgumentException('non-nullable pets cannot be null');
        }
        $this->container['pets'] = $pets;

        return $this;
    }

    /**
     * Gets rent_amount
     *
     * @return float|null
     */
    public function getRentAmount(): ?float
    {
        return $this->container['rent_amount'];
    }

    /**
     * Sets rent_amount
     *
     * @param float|null $rent_amount The new rent for the stay, in the booking's currency; Vrbo adds its fees and taxes.
     *
     * @return $this
     */
    public function setRentAmount(?float $rent_amount): static
    {
        if (is_null($rent_amount)) {
            throw new InvalidArgumentException('non-nullable rent_amount cannot be null');
        }
        $this->container['rent_amount'] = $rent_amount;

        return $this;
    }

    /**
     * Gets keep_original_price
     *
     * @return bool|null
     */
    public function getKeepOriginalPrice(): ?bool
    {
        return $this->container['keep_original_price'];
    }

    /**
     * Sets keep_original_price
     *
     * @param bool|null $keep_original_price Change the stay without changing what the guest pays.
     *
     * @return $this
     */
    public function setKeepOriginalPrice(?bool $keep_original_price): static
    {
        if (is_null($keep_original_price)) {
            throw new InvalidArgumentException('non-nullable keep_original_price cannot be null');
        }
        $this->container['keep_original_price'] = $keep_original_price;

        return $this;
    }

    /**
     * Gets payment_due_date
     *
     * @return \DateTime|null
     */
    public function getPaymentDueDate(): ?\DateTime
    {
        return $this->container['payment_due_date'];
    }

    /**
     * Sets payment_due_date
     *
     * @param \DateTime|null $payment_due_date When the guest must pay any difference (Vrbo's default otherwise).
     *
     * @return $this
     */
    public function setPaymentDueDate(?\DateTime $payment_due_date): static
    {
        if (is_null($payment_due_date)) {
            throw new InvalidArgumentException('non-nullable payment_due_date cannot be null');
        }
        $this->container['payment_due_date'] = $payment_due_date;

        return $this;
    }

    /**
     * Gets preview
     *
     * @return bool|null
     */
    public function getPreview(): ?bool
    {
        return $this->container['preview'];
    }

    /**
     * Sets preview
     *
     * @param bool|null $preview Vrbo's dry run only: nothing is changed.
     *
     * @return $this
     */
    public function setPreview(?bool $preview): static
    {
        if (is_null($preview)) {
            throw new InvalidArgumentException('non-nullable preview cannot be null');
        }
        $this->container['preview'] = $preview;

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


