<?php
/**
 * BookingPricingRateUpdateRestrictions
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
 * BookingPricingRateUpdateRestrictions Class Doc Comment
 *
 * @description Length-of-stay and arrival restrictions for the nights in this update. Omit a field to leave that restriction untouched — nothing you do not state is changed.  These are written on Booking.com&#39;s availability notification, which is the wire that carries a restriction when no inventory changes hands. Sending them alongside a price is supported: the prices and the restrictions are two writes, and the response reports each one separately (&#x60;price&#x60; and &#x60;restrictions&#x60;), so a half that lands is never reported as a failure and a half that is refused is never reported as applied.  The advance booking window (&#x60;minAdvanceRes&#x60; / &#x60;maxAdvanceRes&#x60;) goes on the same notification, beside each night&#39;s own open/closed status, which Repull reads first so a closed night stays closed.  &#x60;exactStayArrival&#x60; is refused with &#x60;422 restriction_not_supported&#x60; naming the field: Repull does not write it, and dropping a restriction you stated would be worse than refusing it. Set it on the rate plan in the Booking.com Extranet.
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class BookingPricingRateUpdateRestrictions implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'BookingPricingRateUpdateRestrictions';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'min_stay' => 'int',
        'max_stay' => 'int',
        'closed_to_arrival' => 'bool',
        'closed_to_departure' => 'bool',
        'min_stay_arrival' => 'int',
        'max_stay_arrival' => 'int',
        'exact_stay_arrival' => 'int',
        'min_advance_res' => 'string',
        'max_advance_res' => 'string'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'min_stay' => null,
        'max_stay' => null,
        'closed_to_arrival' => null,
        'closed_to_departure' => null,
        'min_stay_arrival' => null,
        'max_stay_arrival' => null,
        'exact_stay_arrival' => null,
        'min_advance_res' => null,
        'max_advance_res' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'min_stay' => true,
        'max_stay' => true,
        'closed_to_arrival' => true,
        'closed_to_departure' => true,
        'min_stay_arrival' => true,
        'max_stay_arrival' => true,
        'exact_stay_arrival' => true,
        'min_advance_res' => true,
        'max_advance_res' => true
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
        'min_stay' => 'minStay',
        'max_stay' => 'maxStay',
        'closed_to_arrival' => 'closedToArrival',
        'closed_to_departure' => 'closedToDeparture',
        'min_stay_arrival' => 'minStayArrival',
        'max_stay_arrival' => 'maxStayArrival',
        'exact_stay_arrival' => 'exactStayArrival',
        'min_advance_res' => 'minAdvanceRes',
        'max_advance_res' => 'maxAdvanceRes'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'min_stay' => 'setMinStay',
        'max_stay' => 'setMaxStay',
        'closed_to_arrival' => 'setClosedToArrival',
        'closed_to_departure' => 'setClosedToDeparture',
        'min_stay_arrival' => 'setMinStayArrival',
        'max_stay_arrival' => 'setMaxStayArrival',
        'exact_stay_arrival' => 'setExactStayArrival',
        'min_advance_res' => 'setMinAdvanceRes',
        'max_advance_res' => 'setMaxAdvanceRes'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'min_stay' => 'getMinStay',
        'max_stay' => 'getMaxStay',
        'closed_to_arrival' => 'getClosedToArrival',
        'closed_to_departure' => 'getClosedToDeparture',
        'min_stay_arrival' => 'getMinStayArrival',
        'max_stay_arrival' => 'getMaxStayArrival',
        'exact_stay_arrival' => 'getExactStayArrival',
        'min_advance_res' => 'getMinAdvanceRes',
        'max_advance_res' => 'getMaxAdvanceRes'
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
        $this->setIfExists('min_stay', $data ?? [], null);
        $this->setIfExists('max_stay', $data ?? [], null);
        $this->setIfExists('closed_to_arrival', $data ?? [], null);
        $this->setIfExists('closed_to_departure', $data ?? [], null);
        $this->setIfExists('min_stay_arrival', $data ?? [], null);
        $this->setIfExists('max_stay_arrival', $data ?? [], null);
        $this->setIfExists('exact_stay_arrival', $data ?? [], null);
        $this->setIfExists('min_advance_res', $data ?? [], null);
        $this->setIfExists('max_advance_res', $data ?? [], null);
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

        if (!is_null($this->container['min_stay']) && ($this->container['min_stay'] > 91)) {
            $invalidProperties[] = "invalid value for 'min_stay', must be smaller than or equal to 91.";
        }

        if (!is_null($this->container['min_stay']) && ($this->container['min_stay'] < 0)) {
            $invalidProperties[] = "invalid value for 'min_stay', must be bigger than or equal to 0.";
        }

        if (!is_null($this->container['max_stay']) && ($this->container['max_stay'] > 90)) {
            $invalidProperties[] = "invalid value for 'max_stay', must be smaller than or equal to 90.";
        }

        if (!is_null($this->container['max_stay']) && ($this->container['max_stay'] < 0)) {
            $invalidProperties[] = "invalid value for 'max_stay', must be bigger than or equal to 0.";
        }

        if (!is_null($this->container['min_stay_arrival']) && ($this->container['min_stay_arrival'] > 91)) {
            $invalidProperties[] = "invalid value for 'min_stay_arrival', must be smaller than or equal to 91.";
        }

        if (!is_null($this->container['min_stay_arrival']) && ($this->container['min_stay_arrival'] < 0)) {
            $invalidProperties[] = "invalid value for 'min_stay_arrival', must be bigger than or equal to 0.";
        }

        if (!is_null($this->container['max_stay_arrival']) && ($this->container['max_stay_arrival'] > 90)) {
            $invalidProperties[] = "invalid value for 'max_stay_arrival', must be smaller than or equal to 90.";
        }

        if (!is_null($this->container['max_stay_arrival']) && ($this->container['max_stay_arrival'] < 0)) {
            $invalidProperties[] = "invalid value for 'max_stay_arrival', must be bigger than or equal to 0.";
        }

        if (!is_null($this->container['min_advance_res']) && !preg_match("/^(\\d+[Dd])?(\\d+[Hh])?$/", $this->container['min_advance_res'])) {
            $invalidProperties[] = "invalid value for 'min_advance_res', must be conform to the pattern /^(\\d+[Dd])?(\\d+[Hh])?$/.";
        }

        if (!is_null($this->container['max_advance_res']) && !preg_match("/^(\\d+[Dd])?(\\d+[Hh])?$/", $this->container['max_advance_res'])) {
            $invalidProperties[] = "invalid value for 'max_advance_res', must be conform to the pattern /^(\\d+[Dd])?(\\d+[Hh])?$/.";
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
     * Gets min_stay
     *
     * @return int|null
     */
    public function getMinStay(): ?int
    {
        return $this->container['min_stay'];
    }

    /**
     * Sets min_stay
     *
     * @param int|null $min_stay Stay-through minimum length of stay — every stay that covers these nights must be at least this long. `1`–`91`; `0` removes the minimum. Booking.com stores a 1-night minimum as no minimum at all, so `minStay: 1` reads back as `0` and is reported as applied. Above `91` returns `422 restriction_out_of_range` (Booking.com would store 91).
     *
     * @return $this
     */
    public function setMinStay(?int $min_stay): static
    {
        if (is_null($min_stay)) {
            array_push($this->openAPINullablesSetToNull, 'min_stay');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('min_stay', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }

        if (!is_null($min_stay) && ($min_stay > 91)) {
            throw new InvalidArgumentException('invalid value for $min_stay when calling BookingPricingRateUpdateRestrictions., must be smaller than or equal to 91.');
        }
        if (!is_null($min_stay) && ($min_stay < 0)) {
            throw new InvalidArgumentException('invalid value for $min_stay when calling BookingPricingRateUpdateRestrictions., must be bigger than or equal to 0.');
        }

        $this->container['min_stay'] = $min_stay;

        return $this;
    }

    /**
     * Gets max_stay
     *
     * @return int|null
     */
    public function getMaxStay(): ?int
    {
        return $this->container['max_stay'];
    }

    /**
     * Sets max_stay
     *
     * @param int|null $max_stay Stay-through maximum length of stay — no stay covering these nights may be longer. `1`–`90`; `0` removes the maximum. Above `90` returns `422 restriction_out_of_range`: Booking.com acknowledges a larger value and then stores no maximum, so send `0` for \"no limit\".
     *
     * @return $this
     */
    public function setMaxStay(?int $max_stay): static
    {
        if (is_null($max_stay)) {
            array_push($this->openAPINullablesSetToNull, 'max_stay');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('max_stay', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }

        if (!is_null($max_stay) && ($max_stay > 90)) {
            throw new InvalidArgumentException('invalid value for $max_stay when calling BookingPricingRateUpdateRestrictions., must be smaller than or equal to 90.');
        }
        if (!is_null($max_stay) && ($max_stay < 0)) {
            throw new InvalidArgumentException('invalid value for $max_stay when calling BookingPricingRateUpdateRestrictions., must be bigger than or equal to 0.');
        }

        $this->container['max_stay'] = $max_stay;

        return $this;
    }

    /**
     * Gets closed_to_arrival
     *
     * @return bool|null
     */
    public function getClosedToArrival(): ?bool
    {
        return $this->container['closed_to_arrival'];
    }

    /**
     * Sets closed_to_arrival
     *
     * @param bool|null $closed_to_arrival Closed-to-arrival — guests may not check in on these nights. `false` clears the flag; omit the field to leave it as it is.
     *
     * @return $this
     */
    public function setClosedToArrival(?bool $closed_to_arrival): static
    {
        if (is_null($closed_to_arrival)) {
            array_push($this->openAPINullablesSetToNull, 'closed_to_arrival');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('closed_to_arrival', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['closed_to_arrival'] = $closed_to_arrival;

        return $this;
    }

    /**
     * Gets closed_to_departure
     *
     * @return bool|null
     */
    public function getClosedToDeparture(): ?bool
    {
        return $this->container['closed_to_departure'];
    }

    /**
     * Sets closed_to_departure
     *
     * @param bool|null $closed_to_departure Closed-to-departure — guests may not check out on these nights. `false` clears the flag; omit the field to leave it as it is.
     *
     * @return $this
     */
    public function setClosedToDeparture(?bool $closed_to_departure): static
    {
        if (is_null($closed_to_departure)) {
            array_push($this->openAPINullablesSetToNull, 'closed_to_departure');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('closed_to_departure', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['closed_to_departure'] = $closed_to_departure;

        return $this;
    }

    /**
     * Gets min_stay_arrival
     *
     * @return int|null
     */
    public function getMinStayArrival(): ?int
    {
        return $this->container['min_stay_arrival'];
    }

    /**
     * Sets min_stay_arrival
     *
     * @param int|null $min_stay_arrival Arrival-based minimum length of stay — applies to stays that START on these nights, rather than any stay covering them. `1`–`91`; `0` removes it. Above `91` returns `422 restriction_out_of_range`.
     *
     * @return $this
     */
    public function setMinStayArrival(?int $min_stay_arrival): static
    {
        if (is_null($min_stay_arrival)) {
            array_push($this->openAPINullablesSetToNull, 'min_stay_arrival');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('min_stay_arrival', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }

        if (!is_null($min_stay_arrival) && ($min_stay_arrival > 91)) {
            throw new InvalidArgumentException('invalid value for $min_stay_arrival when calling BookingPricingRateUpdateRestrictions., must be smaller than or equal to 91.');
        }
        if (!is_null($min_stay_arrival) && ($min_stay_arrival < 0)) {
            throw new InvalidArgumentException('invalid value for $min_stay_arrival when calling BookingPricingRateUpdateRestrictions., must be bigger than or equal to 0.');
        }

        $this->container['min_stay_arrival'] = $min_stay_arrival;

        return $this;
    }

    /**
     * Gets max_stay_arrival
     *
     * @return int|null
     */
    public function getMaxStayArrival(): ?int
    {
        return $this->container['max_stay_arrival'];
    }

    /**
     * Sets max_stay_arrival
     *
     * @param int|null $max_stay_arrival Arrival-based maximum length of stay — the longest stay that may START on these nights. `1`–`90`; `0` removes the maximum. Above `90` (for example `365`) returns `422 restriction_out_of_range`: Booking.com acknowledges it and then stores no maximum (`0`), so send `0` for \"no limit\".
     *
     * @return $this
     */
    public function setMaxStayArrival(?int $max_stay_arrival): static
    {
        if (is_null($max_stay_arrival)) {
            array_push($this->openAPINullablesSetToNull, 'max_stay_arrival');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('max_stay_arrival', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }

        if (!is_null($max_stay_arrival) && ($max_stay_arrival > 90)) {
            throw new InvalidArgumentException('invalid value for $max_stay_arrival when calling BookingPricingRateUpdateRestrictions., must be smaller than or equal to 90.');
        }
        if (!is_null($max_stay_arrival) && ($max_stay_arrival < 0)) {
            throw new InvalidArgumentException('invalid value for $max_stay_arrival when calling BookingPricingRateUpdateRestrictions., must be bigger than or equal to 0.');
        }

        $this->container['max_stay_arrival'] = $max_stay_arrival;

        return $this;
    }

    /**
     * Gets exact_stay_arrival
     *
     * @return int|null
     * @deprecated
     */
    public function getExactStayArrival(): ?int
    {
        return $this->container['exact_stay_arrival'];
    }

    /**
     * Sets exact_stay_arrival
     *
     * @param int|null $exact_stay_arrival Refused. Repull does not write an exact arrival-based stay length to Booking.com; sending it returns `422 restriction_not_supported` naming `updates[N].restrictions.exactStayArrival`. Set it on the rate plan in the Booking.com Extranet.
     *
     * @return $this
     * @deprecated
     */
    public function setExactStayArrival(?int $exact_stay_arrival): static
    {
        if (is_null($exact_stay_arrival)) {
            array_push($this->openAPINullablesSetToNull, 'exact_stay_arrival');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('exact_stay_arrival', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['exact_stay_arrival'] = $exact_stay_arrival;

        return $this;
    }

    /**
     * Gets min_advance_res
     *
     * @return string|null
     */
    public function getMinAdvanceRes(): ?string
    {
        return $this->container['min_advance_res'];
    }

    /**
     * Sets min_advance_res
     *
     * @param string|null $min_advance_res Minimum advance booking window — how long before a night (counted to 24:00 on that night, property time) a guest must book it. Booking.com's format: days and/or hours as `nD`, `nH` or `nDnH` (`\"2D\"`, `\"12H\"`, `\"1D6H\"`), at most `\"360D\"`. `\"0D\"` removes it. Anything else returns `422 restriction_out_of_range`. Booking.com keeps the window per night beside the night's own open/closed status, so Repull reads each night first and writes it back with that status — a closed night stays closed. Read back after the write like the other restrictions (`verification.rows`, where no window reads as `\"0D\"`).
     *
     * @return $this
     */
    public function setMinAdvanceRes(?string $min_advance_res): static
    {
        if (is_null($min_advance_res)) {
            array_push($this->openAPINullablesSetToNull, 'min_advance_res');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('min_advance_res', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }

        if (!is_null($min_advance_res) && (!preg_match("/^(\\d+[Dd])?(\\d+[Hh])?$/", ObjectSerializer::toString($min_advance_res)))) {
            throw new InvalidArgumentException("invalid value for \$min_advance_res when calling BookingPricingRateUpdateRestrictions., must conform to the pattern /^(\\d+[Dd])?(\\d+[Hh])?$/.");
        }

        $this->container['min_advance_res'] = $min_advance_res;

        return $this;
    }

    /**
     * Gets max_advance_res
     *
     * @return string|null
     */
    public function getMaxAdvanceRes(): ?string
    {
        return $this->container['max_advance_res'];
    }

    /**
     * Sets max_advance_res
     *
     * @param string|null $max_advance_res Maximum advance booking window — how far ahead a guest may book a night. Same format and limits as `minAdvanceRes` (`nD`, `nH` or `nDnH`, at most `\"360D\"`; `\"0D\"` removes it). Send only the one you want to change: the other is left as it is.
     *
     * @return $this
     */
    public function setMaxAdvanceRes(?string $max_advance_res): static
    {
        if (is_null($max_advance_res)) {
            array_push($this->openAPINullablesSetToNull, 'max_advance_res');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('max_advance_res', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }

        if (!is_null($max_advance_res) && (!preg_match("/^(\\d+[Dd])?(\\d+[Hh])?$/", ObjectSerializer::toString($max_advance_res)))) {
            throw new InvalidArgumentException("invalid value for \$max_advance_res when calling BookingPricingRateUpdateRestrictions., must conform to the pattern /^(\\d+[Dd])?(\\d+[Hh])?$/.");
        }

        $this->container['max_advance_res'] = $max_advance_res;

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


