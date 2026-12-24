<?php
/**
 * BookingContentRules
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
 * BookingContentRules Class Doc Comment
 *
 * @description House rules and stay terms as the property&#39;s Booking.com policies page states them. Extranet-connected properties only; null until that page has been read.
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class BookingContentRules implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'BookingContentRules';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'check_in' => '\Repull\Model\BookingContentRulesCheckIn',
        'check_out' => '\Repull\Model\BookingContentRulesCheckIn',
        'house_rules' => 'string[]',
        'children' => '\Repull\Model\BookingContentRulesChildren',
        'age_restriction' => '\Repull\Model\BookingContentRulesAgeRestriction',
        'internet' => 'string',
        'parking' => 'string',
        'damage_deposit' => 'string',
        'additional_charges' => 'string[]',
        'accepted_cards' => 'string[]',
        'check_in_method' => 'string[]',
        'max_length_of_stay' => 'int'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'check_in' => null,
        'check_out' => null,
        'house_rules' => null,
        'children' => null,
        'age_restriction' => null,
        'internet' => null,
        'parking' => null,
        'damage_deposit' => null,
        'additional_charges' => null,
        'accepted_cards' => null,
        'check_in_method' => null,
        'max_length_of_stay' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'check_in' => false,
        'check_out' => false,
        'house_rules' => false,
        'children' => false,
        'age_restriction' => true,
        'internet' => true,
        'parking' => true,
        'damage_deposit' => true,
        'additional_charges' => false,
        'accepted_cards' => false,
        'check_in_method' => false,
        'max_length_of_stay' => true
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
        'check_in' => 'checkIn',
        'check_out' => 'checkOut',
        'house_rules' => 'houseRules',
        'children' => 'children',
        'age_restriction' => 'ageRestriction',
        'internet' => 'internet',
        'parking' => 'parking',
        'damage_deposit' => 'damageDeposit',
        'additional_charges' => 'additionalCharges',
        'accepted_cards' => 'acceptedCards',
        'check_in_method' => 'checkInMethod',
        'max_length_of_stay' => 'maxLengthOfStay'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'check_in' => 'setCheckIn',
        'check_out' => 'setCheckOut',
        'house_rules' => 'setHouseRules',
        'children' => 'setChildren',
        'age_restriction' => 'setAgeRestriction',
        'internet' => 'setInternet',
        'parking' => 'setParking',
        'damage_deposit' => 'setDamageDeposit',
        'additional_charges' => 'setAdditionalCharges',
        'accepted_cards' => 'setAcceptedCards',
        'check_in_method' => 'setCheckInMethod',
        'max_length_of_stay' => 'setMaxLengthOfStay'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'check_in' => 'getCheckIn',
        'check_out' => 'getCheckOut',
        'house_rules' => 'getHouseRules',
        'children' => 'getChildren',
        'age_restriction' => 'getAgeRestriction',
        'internet' => 'getInternet',
        'parking' => 'getParking',
        'damage_deposit' => 'getDamageDeposit',
        'additional_charges' => 'getAdditionalCharges',
        'accepted_cards' => 'getAcceptedCards',
        'check_in_method' => 'getCheckInMethod',
        'max_length_of_stay' => 'getMaxLengthOfStay'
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
        $this->setIfExists('check_in', $data ?? [], null);
        $this->setIfExists('check_out', $data ?? [], null);
        $this->setIfExists('house_rules', $data ?? [], null);
        $this->setIfExists('children', $data ?? [], null);
        $this->setIfExists('age_restriction', $data ?? [], null);
        $this->setIfExists('internet', $data ?? [], null);
        $this->setIfExists('parking', $data ?? [], null);
        $this->setIfExists('damage_deposit', $data ?? [], null);
        $this->setIfExists('additional_charges', $data ?? [], null);
        $this->setIfExists('accepted_cards', $data ?? [], null);
        $this->setIfExists('check_in_method', $data ?? [], null);
        $this->setIfExists('max_length_of_stay', $data ?? [], null);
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
     * Gets check_in
     *
     * @return \Repull\Model\BookingContentRulesCheckIn|null
     */
    public function getCheckIn(): ?\Repull\Model\BookingContentRulesCheckIn
    {
        return $this->container['check_in'];
    }

    /**
     * Sets check_in
     *
     * @param \Repull\Model\BookingContentRulesCheckIn|null $check_in check_in
     *
     * @return $this
     */
    public function setCheckIn(?\Repull\Model\BookingContentRulesCheckIn $check_in): static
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
     * @return \Repull\Model\BookingContentRulesCheckIn|null
     */
    public function getCheckOut(): ?\Repull\Model\BookingContentRulesCheckIn
    {
        return $this->container['check_out'];
    }

    /**
     * Sets check_out
     *
     * @param \Repull\Model\BookingContentRulesCheckIn|null $check_out check_out
     *
     * @return $this
     */
    public function setCheckOut(?\Repull\Model\BookingContentRulesCheckIn $check_out): static
    {
        if (is_null($check_out)) {
            throw new InvalidArgumentException('non-nullable check_out cannot be null');
        }
        $this->container['check_out'] = $check_out;

        return $this;
    }

    /**
     * Gets house_rules
     *
     * @return string[]|null
     */
    public function getHouseRules(): ?array
    {
        return $this->container['house_rules'];
    }

    /**
     * Sets house_rules
     *
     * @param string[]|null $house_rules e.g. `Pets are not allowed.`
     *
     * @return $this
     */
    public function setHouseRules(?array $house_rules): static
    {
        if (is_null($house_rules)) {
            throw new InvalidArgumentException('non-nullable house_rules cannot be null');
        }
        $this->container['house_rules'] = $house_rules;

        return $this;
    }

    /**
     * Gets children
     *
     * @return \Repull\Model\BookingContentRulesChildren|null
     */
    public function getChildren(): ?\Repull\Model\BookingContentRulesChildren
    {
        return $this->container['children'];
    }

    /**
     * Sets children
     *
     * @param \Repull\Model\BookingContentRulesChildren|null $children children
     *
     * @return $this
     */
    public function setChildren(?\Repull\Model\BookingContentRulesChildren $children): static
    {
        if (is_null($children)) {
            throw new InvalidArgumentException('non-nullable children cannot be null');
        }
        $this->container['children'] = $children;

        return $this;
    }

    /**
     * Gets age_restriction
     *
     * @return \Repull\Model\BookingContentRulesAgeRestriction|null
     */
    public function getAgeRestriction(): ?\Repull\Model\BookingContentRulesAgeRestriction
    {
        return $this->container['age_restriction'];
    }

    /**
     * Sets age_restriction
     *
     * @param \Repull\Model\BookingContentRulesAgeRestriction|null $age_restriction age_restriction
     *
     * @return $this
     */
    public function setAgeRestriction(?\Repull\Model\BookingContentRulesAgeRestriction $age_restriction): static
    {
        if (is_null($age_restriction)) {
            array_push($this->openAPINullablesSetToNull, 'age_restriction');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('age_restriction', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['age_restriction'] = $age_restriction;

        return $this;
    }

    /**
     * Gets internet
     *
     * @return string|null
     */
    public function getInternet(): ?string
    {
        return $this->container['internet'];
    }

    /**
     * Sets internet
     *
     * @param string|null $internet internet
     *
     * @return $this
     */
    public function setInternet(?string $internet): static
    {
        if (is_null($internet)) {
            array_push($this->openAPINullablesSetToNull, 'internet');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('internet', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['internet'] = $internet;

        return $this;
    }

    /**
     * Gets parking
     *
     * @return string|null
     */
    public function getParking(): ?string
    {
        return $this->container['parking'];
    }

    /**
     * Sets parking
     *
     * @param string|null $parking parking
     *
     * @return $this
     */
    public function setParking(?string $parking): static
    {
        if (is_null($parking)) {
            array_push($this->openAPINullablesSetToNull, 'parking');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('parking', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['parking'] = $parking;

        return $this;
    }

    /**
     * Gets damage_deposit
     *
     * @return string|null
     */
    public function getDamageDeposit(): ?string
    {
        return $this->container['damage_deposit'];
    }

    /**
     * Sets damage_deposit
     *
     * @param string|null $damage_deposit damage_deposit
     *
     * @return $this
     */
    public function setDamageDeposit(?string $damage_deposit): static
    {
        if (is_null($damage_deposit)) {
            array_push($this->openAPINullablesSetToNull, 'damage_deposit');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('damage_deposit', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['damage_deposit'] = $damage_deposit;

        return $this;
    }

    /**
     * Gets additional_charges
     *
     * @return string[]|null
     */
    public function getAdditionalCharges(): ?array
    {
        return $this->container['additional_charges'];
    }

    /**
     * Sets additional_charges
     *
     * @param string[]|null $additional_charges e.g. a city or environment fee not included in the price.
     *
     * @return $this
     */
    public function setAdditionalCharges(?array $additional_charges): static
    {
        if (is_null($additional_charges)) {
            throw new InvalidArgumentException('non-nullable additional_charges cannot be null');
        }
        $this->container['additional_charges'] = $additional_charges;

        return $this;
    }

    /**
     * Gets accepted_cards
     *
     * @return string[]|null
     */
    public function getAcceptedCards(): ?array
    {
        return $this->container['accepted_cards'];
    }

    /**
     * Sets accepted_cards
     *
     * @param string[]|null $accepted_cards accepted_cards
     *
     * @return $this
     */
    public function setAcceptedCards(?array $accepted_cards): static
    {
        if (is_null($accepted_cards)) {
            throw new InvalidArgumentException('non-nullable accepted_cards cannot be null');
        }
        $this->container['accepted_cards'] = $accepted_cards;

        return $this;
    }

    /**
     * Gets check_in_method
     *
     * @return string[]|null
     */
    public function getCheckInMethod(): ?array
    {
        return $this->container['check_in_method'];
    }

    /**
     * Sets check_in_method
     *
     * @param string[]|null $check_in_method How guests get in, and what to do if that fails.
     *
     * @return $this
     */
    public function setCheckInMethod(?array $check_in_method): static
    {
        if (is_null($check_in_method)) {
            throw new InvalidArgumentException('non-nullable check_in_method cannot be null');
        }
        $this->container['check_in_method'] = $check_in_method;

        return $this;
    }

    /**
     * Gets max_length_of_stay
     *
     * @return int|null
     */
    public function getMaxLengthOfStay(): ?int
    {
        return $this->container['max_length_of_stay'];
    }

    /**
     * Sets max_length_of_stay
     *
     * @param int|null $max_length_of_stay Longest stay in nights.
     *
     * @return $this
     */
    public function setMaxLengthOfStay(?int $max_length_of_stay): static
    {
        if (is_null($max_length_of_stay)) {
            array_push($this->openAPINullablesSetToNull, 'max_length_of_stay');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('max_length_of_stay', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['max_length_of_stay'] = $max_length_of_stay;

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


