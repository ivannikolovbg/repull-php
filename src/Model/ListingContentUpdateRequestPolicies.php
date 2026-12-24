<?php
/**
 * ListingContentUpdateRequestPolicies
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
 * ListingContentUpdateRequestPolicies Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class ListingContentUpdateRequestPolicies implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'ListingContentUpdateRequest_policies';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'check_in_time_start' => 'string',
        'check_in_time_end' => 'string',
        'check_out_time' => 'string',
        'house_rules' => 'string',
        'cancellation_policy' => 'string',
        'cancellation' => 'string',
        'allows_children' => 'bool',
        'allows_infants' => 'bool',
        'children_not_allowed_details' => 'string',
        'allows_pets' => 'bool',
        'allows_smoking' => 'bool',
        'allows_events' => 'bool',
        'pet_fee' => 'float',
        'damage_deposit' => 'float',
        'quiet_hours_start' => 'string',
        'quiet_hours_end' => 'string',
        'check_in_method' => 'string',
        'check_in_instruction' => 'string',
        'guest_safety_disclosures' => '\Repull\Model\AirbnbSafetyDisclosure[]',
        'booking' => '\Repull\Model\ListingContentUpdateRequestPoliciesBooking'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'check_in_time_start' => null,
        'check_in_time_end' => null,
        'check_out_time' => null,
        'house_rules' => null,
        'cancellation_policy' => null,
        'cancellation' => null,
        'allows_children' => null,
        'allows_infants' => null,
        'children_not_allowed_details' => null,
        'allows_pets' => null,
        'allows_smoking' => null,
        'allows_events' => null,
        'pet_fee' => null,
        'damage_deposit' => null,
        'quiet_hours_start' => null,
        'quiet_hours_end' => null,
        'check_in_method' => null,
        'check_in_instruction' => null,
        'guest_safety_disclosures' => null,
        'booking' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'check_in_time_start' => true,
        'check_in_time_end' => true,
        'check_out_time' => true,
        'house_rules' => true,
        'cancellation_policy' => true,
        'cancellation' => true,
        'allows_children' => true,
        'allows_infants' => true,
        'children_not_allowed_details' => true,
        'allows_pets' => true,
        'allows_smoking' => true,
        'allows_events' => true,
        'pet_fee' => true,
        'damage_deposit' => true,
        'quiet_hours_start' => true,
        'quiet_hours_end' => true,
        'check_in_method' => true,
        'check_in_instruction' => true,
        'guest_safety_disclosures' => true,
        'booking' => true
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
        'check_in_time_start' => 'checkInTimeStart',
        'check_in_time_end' => 'checkInTimeEnd',
        'check_out_time' => 'checkOutTime',
        'house_rules' => 'houseRules',
        'cancellation_policy' => 'cancellationPolicy',
        'cancellation' => 'cancellation',
        'allows_children' => 'allowsChildren',
        'allows_infants' => 'allowsInfants',
        'children_not_allowed_details' => 'childrenNotAllowedDetails',
        'allows_pets' => 'allowsPets',
        'allows_smoking' => 'allowsSmoking',
        'allows_events' => 'allowsEvents',
        'pet_fee' => 'petFee',
        'damage_deposit' => 'damageDeposit',
        'quiet_hours_start' => 'quietHoursStart',
        'quiet_hours_end' => 'quietHoursEnd',
        'check_in_method' => 'checkInMethod',
        'check_in_instruction' => 'checkInInstruction',
        'guest_safety_disclosures' => 'guestSafetyDisclosures',
        'booking' => 'booking'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'check_in_time_start' => 'setCheckInTimeStart',
        'check_in_time_end' => 'setCheckInTimeEnd',
        'check_out_time' => 'setCheckOutTime',
        'house_rules' => 'setHouseRules',
        'cancellation_policy' => 'setCancellationPolicy',
        'cancellation' => 'setCancellation',
        'allows_children' => 'setAllowsChildren',
        'allows_infants' => 'setAllowsInfants',
        'children_not_allowed_details' => 'setChildrenNotAllowedDetails',
        'allows_pets' => 'setAllowsPets',
        'allows_smoking' => 'setAllowsSmoking',
        'allows_events' => 'setAllowsEvents',
        'pet_fee' => 'setPetFee',
        'damage_deposit' => 'setDamageDeposit',
        'quiet_hours_start' => 'setQuietHoursStart',
        'quiet_hours_end' => 'setQuietHoursEnd',
        'check_in_method' => 'setCheckInMethod',
        'check_in_instruction' => 'setCheckInInstruction',
        'guest_safety_disclosures' => 'setGuestSafetyDisclosures',
        'booking' => 'setBooking'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'check_in_time_start' => 'getCheckInTimeStart',
        'check_in_time_end' => 'getCheckInTimeEnd',
        'check_out_time' => 'getCheckOutTime',
        'house_rules' => 'getHouseRules',
        'cancellation_policy' => 'getCancellationPolicy',
        'cancellation' => 'getCancellation',
        'allows_children' => 'getAllowsChildren',
        'allows_infants' => 'getAllowsInfants',
        'children_not_allowed_details' => 'getChildrenNotAllowedDetails',
        'allows_pets' => 'getAllowsPets',
        'allows_smoking' => 'getAllowsSmoking',
        'allows_events' => 'getAllowsEvents',
        'pet_fee' => 'getPetFee',
        'damage_deposit' => 'getDamageDeposit',
        'quiet_hours_start' => 'getQuietHoursStart',
        'quiet_hours_end' => 'getQuietHoursEnd',
        'check_in_method' => 'getCheckInMethod',
        'check_in_instruction' => 'getCheckInInstruction',
        'guest_safety_disclosures' => 'getGuestSafetyDisclosures',
        'booking' => 'getBooking'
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

    public const CHECK_IN_METHOD_LOCKBOX = 'lockbox';
    public const CHECK_IN_METHOD_SMARTLOCK = 'smartlock';
    public const CHECK_IN_METHOD_KEYPAD = 'keypad';
    public const CHECK_IN_METHOD_HOST_CHECKIN = 'host_checkin';
    public const CHECK_IN_METHOD_DOORMAN_ENTRY = 'doorman_entry';
    public const CHECK_IN_METHOD_OTHER_CHECKIN = 'other_checkin';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getCheckInMethodAllowableValues()
    {
        return [
            self::CHECK_IN_METHOD_LOCKBOX,
            self::CHECK_IN_METHOD_SMARTLOCK,
            self::CHECK_IN_METHOD_KEYPAD,
            self::CHECK_IN_METHOD_HOST_CHECKIN,
            self::CHECK_IN_METHOD_DOORMAN_ENTRY,
            self::CHECK_IN_METHOD_OTHER_CHECKIN,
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
        $this->setIfExists('check_in_time_start', $data ?? [], null);
        $this->setIfExists('check_in_time_end', $data ?? [], null);
        $this->setIfExists('check_out_time', $data ?? [], null);
        $this->setIfExists('house_rules', $data ?? [], null);
        $this->setIfExists('cancellation_policy', $data ?? [], null);
        $this->setIfExists('cancellation', $data ?? [], null);
        $this->setIfExists('allows_children', $data ?? [], null);
        $this->setIfExists('allows_infants', $data ?? [], null);
        $this->setIfExists('children_not_allowed_details', $data ?? [], null);
        $this->setIfExists('allows_pets', $data ?? [], null);
        $this->setIfExists('allows_smoking', $data ?? [], null);
        $this->setIfExists('allows_events', $data ?? [], null);
        $this->setIfExists('pet_fee', $data ?? [], null);
        $this->setIfExists('damage_deposit', $data ?? [], null);
        $this->setIfExists('quiet_hours_start', $data ?? [], null);
        $this->setIfExists('quiet_hours_end', $data ?? [], null);
        $this->setIfExists('check_in_method', $data ?? [], null);
        $this->setIfExists('check_in_instruction', $data ?? [], null);
        $this->setIfExists('guest_safety_disclosures', $data ?? [], null);
        $this->setIfExists('booking', $data ?? [], null);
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

        if (!is_null($this->container['children_not_allowed_details']) && (mb_strlen($this->container['children_not_allowed_details']) > 1000)) {
            $invalidProperties[] = "invalid value for 'children_not_allowed_details', the character length must be smaller than or equal to 1000.";
        }

        if (!is_null($this->container['pet_fee']) && ($this->container['pet_fee'] < 0)) {
            $invalidProperties[] = "invalid value for 'pet_fee', must be bigger than or equal to 0.";
        }

        if (!is_null($this->container['damage_deposit']) && ($this->container['damage_deposit'] < 0)) {
            $invalidProperties[] = "invalid value for 'damage_deposit', must be bigger than or equal to 0.";
        }

        $allowedValues = self::getCheckInMethodAllowableValues();
        if (!is_null($this->container['check_in_method']) && !in_array($this->container['check_in_method'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'check_in_method', must be one of '%s'",
                $this->container['check_in_method'],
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
     * Gets check_in_time_start
     *
     * @return string|null
     */
    public function getCheckInTimeStart(): ?string
    {
        return $this->container['check_in_time_start'];
    }

    /**
     * Sets check_in_time_start
     *
     * @param string|null $check_in_time_start e.g. \"15\" (3pm).
     *
     * @return $this
     */
    public function setCheckInTimeStart(?string $check_in_time_start): static
    {
        if (is_null($check_in_time_start)) {
            array_push($this->openAPINullablesSetToNull, 'check_in_time_start');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('check_in_time_start', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['check_in_time_start'] = $check_in_time_start;

        return $this;
    }

    /**
     * Gets check_in_time_end
     *
     * @return string|null
     */
    public function getCheckInTimeEnd(): ?string
    {
        return $this->container['check_in_time_end'];
    }

    /**
     * Sets check_in_time_end
     *
     * @param string|null $check_in_time_end check_in_time_end
     *
     * @return $this
     */
    public function setCheckInTimeEnd(?string $check_in_time_end): static
    {
        if (is_null($check_in_time_end)) {
            array_push($this->openAPINullablesSetToNull, 'check_in_time_end');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('check_in_time_end', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['check_in_time_end'] = $check_in_time_end;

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
     * @param string|null $check_out_time e.g. \"11\" (11am).
     *
     * @return $this
     */
    public function setCheckOutTime(?string $check_out_time): static
    {
        if (is_null($check_out_time)) {
            array_push($this->openAPINullablesSetToNull, 'check_out_time');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('check_out_time', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['check_out_time'] = $check_out_time;

        return $this;
    }

    /**
     * Gets house_rules
     *
     * @return string|null
     */
    public function getHouseRules(): ?string
    {
        return $this->container['house_rules'];
    }

    /**
     * Sets house_rules
     *
     * @param string|null $house_rules Free-text house rules.
     *
     * @return $this
     */
    public function setHouseRules(?string $house_rules): static
    {
        if (is_null($house_rules)) {
            array_push($this->openAPINullablesSetToNull, 'house_rules');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('house_rules', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['house_rules'] = $house_rules;

        return $this;
    }

    /**
     * Gets cancellation_policy
     *
     * @return string|null
     */
    public function getCancellationPolicy(): ?string
    {
        return $this->container['cancellation_policy'];
    }

    /**
     * Sets cancellation_policy
     *
     * @param string|null $cancellation_policy Cancellation policy slug/label.
     *
     * @return $this
     */
    public function setCancellationPolicy(?string $cancellation_policy): static
    {
        if (is_null($cancellation_policy)) {
            array_push($this->openAPINullablesSetToNull, 'cancellation_policy');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('cancellation_policy', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['cancellation_policy'] = $cancellation_policy;

        return $this;
    }

    /**
     * Gets cancellation
     *
     * @return string|null
     */
    public function getCancellation(): ?string
    {
        return $this->container['cancellation'];
    }

    /**
     * Sets cancellation
     *
     * @param string|null $cancellation Alias for `cancellationPolicy`.
     *
     * @return $this
     */
    public function setCancellation(?string $cancellation): static
    {
        if (is_null($cancellation)) {
            array_push($this->openAPINullablesSetToNull, 'cancellation');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('cancellation', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['cancellation'] = $cancellation;

        return $this;
    }

    /**
     * Gets allows_children
     *
     * @return bool|null
     */
    public function getAllowsChildren(): ?bool
    {
        return $this->container['allows_children'];
    }

    /**
     * Sets allows_children
     *
     * @param bool|null $allows_children allows_children
     *
     * @return $this
     */
    public function setAllowsChildren(?bool $allows_children): static
    {
        if (is_null($allows_children)) {
            array_push($this->openAPINullablesSetToNull, 'allows_children');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('allows_children', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['allows_children'] = $allows_children;

        return $this;
    }

    /**
     * Gets allows_infants
     *
     * @return bool|null
     */
    public function getAllowsInfants(): ?bool
    {
        return $this->container['allows_infants'];
    }

    /**
     * Sets allows_infants
     *
     * @param bool|null $allows_infants allows_infants
     *
     * @return $this
     */
    public function setAllowsInfants(?bool $allows_infants): static
    {
        if (is_null($allows_infants)) {
            array_push($this->openAPINullablesSetToNull, 'allows_infants');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('allows_infants', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['allows_infants'] = $allows_infants;

        return $this;
    }

    /**
     * Gets children_not_allowed_details
     *
     * @return string|null
     */
    public function getChildrenNotAllowedDetails(): ?string
    {
        return $this->container['children_not_allowed_details'];
    }

    /**
     * Sets children_not_allowed_details
     *
     * @param string|null $children_not_allowed_details Why the place is not suitable for children or infants. Airbnb requires it when `allowsChildren` or `allowsInfants` is false, and the Airbnb publish sends it with that setting. `null` clears it.
     *
     * @return $this
     */
    public function setChildrenNotAllowedDetails(?string $children_not_allowed_details): static
    {
        if (is_null($children_not_allowed_details)) {
            array_push($this->openAPINullablesSetToNull, 'children_not_allowed_details');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('children_not_allowed_details', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        if (!is_null($children_not_allowed_details) && (mb_strlen($children_not_allowed_details) > 1000)) {
            throw new InvalidArgumentException('invalid length for $children_not_allowed_details when calling ListingContentUpdateRequestPolicies., must be smaller than or equal to 1000.');
        }

        $this->container['children_not_allowed_details'] = $children_not_allowed_details;

        return $this;
    }

    /**
     * Gets allows_pets
     *
     * @return bool|null
     */
    public function getAllowsPets(): ?bool
    {
        return $this->container['allows_pets'];
    }

    /**
     * Sets allows_pets
     *
     * @param bool|null $allows_pets allows_pets
     *
     * @return $this
     */
    public function setAllowsPets(?bool $allows_pets): static
    {
        if (is_null($allows_pets)) {
            array_push($this->openAPINullablesSetToNull, 'allows_pets');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('allows_pets', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['allows_pets'] = $allows_pets;

        return $this;
    }

    /**
     * Gets allows_smoking
     *
     * @return bool|null
     */
    public function getAllowsSmoking(): ?bool
    {
        return $this->container['allows_smoking'];
    }

    /**
     * Sets allows_smoking
     *
     * @param bool|null $allows_smoking allows_smoking
     *
     * @return $this
     */
    public function setAllowsSmoking(?bool $allows_smoking): static
    {
        if (is_null($allows_smoking)) {
            array_push($this->openAPINullablesSetToNull, 'allows_smoking');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('allows_smoking', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['allows_smoking'] = $allows_smoking;

        return $this;
    }

    /**
     * Gets allows_events
     *
     * @return bool|null
     */
    public function getAllowsEvents(): ?bool
    {
        return $this->container['allows_events'];
    }

    /**
     * Sets allows_events
     *
     * @param bool|null $allows_events allows_events
     *
     * @return $this
     */
    public function setAllowsEvents(?bool $allows_events): static
    {
        if (is_null($allows_events)) {
            array_push($this->openAPINullablesSetToNull, 'allows_events');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('allows_events', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['allows_events'] = $allows_events;

        return $this;
    }

    /**
     * Gets pet_fee
     *
     * @return float|null
     */
    public function getPetFee(): ?float
    {
        return $this->container['pet_fee'];
    }

    /**
     * Sets pet_fee
     *
     * @param float|null $pet_fee Pet fee per stay. Sent to Airbnb as its pet fee and to Booking.com where pets are allowed there. `0` removes it.
     *
     * @return $this
     */
    public function setPetFee(?float $pet_fee): static
    {
        if (is_null($pet_fee)) {
            array_push($this->openAPINullablesSetToNull, 'pet_fee');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('pet_fee', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }

        if (!is_null($pet_fee) && ($pet_fee < 0)) {
            throw new InvalidArgumentException('invalid value for $pet_fee when calling ListingContentUpdateRequestPolicies., must be bigger than or equal to 0.');
        }

        $this->container['pet_fee'] = $pet_fee;

        return $this;
    }

    /**
     * Gets damage_deposit
     *
     * @return float|null
     */
    public function getDamageDeposit(): ?float
    {
        return $this->container['damage_deposit'];
    }

    /**
     * Sets damage_deposit
     *
     * @param float|null $damage_deposit Damage deposit, sent to Booking.com as its damage policy (Booking.com takes at most 300). The Airbnb security deposit is `pricing.securityDeposit`.
     *
     * @return $this
     */
    public function setDamageDeposit(?float $damage_deposit): static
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

        if (!is_null($damage_deposit) && ($damage_deposit < 0)) {
            throw new InvalidArgumentException('invalid value for $damage_deposit when calling ListingContentUpdateRequestPolicies., must be bigger than or equal to 0.');
        }

        $this->container['damage_deposit'] = $damage_deposit;

        return $this;
    }

    /**
     * Gets quiet_hours_start
     *
     * @return string|null
     */
    public function getQuietHoursStart(): ?string
    {
        return $this->container['quiet_hours_start'];
    }

    /**
     * Sets quiet_hours_start
     *
     * @param string|null $quiet_hours_start Quiet-hours window start, e.g. \"22:00\". Distributed to Airbnb by the publish path.
     *
     * @return $this
     */
    public function setQuietHoursStart(?string $quiet_hours_start): static
    {
        if (is_null($quiet_hours_start)) {
            array_push($this->openAPINullablesSetToNull, 'quiet_hours_start');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('quiet_hours_start', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['quiet_hours_start'] = $quiet_hours_start;

        return $this;
    }

    /**
     * Gets quiet_hours_end
     *
     * @return string|null
     */
    public function getQuietHoursEnd(): ?string
    {
        return $this->container['quiet_hours_end'];
    }

    /**
     * Sets quiet_hours_end
     *
     * @param string|null $quiet_hours_end quiet_hours_end
     *
     * @return $this
     */
    public function setQuietHoursEnd(?string $quiet_hours_end): static
    {
        if (is_null($quiet_hours_end)) {
            array_push($this->openAPINullablesSetToNull, 'quiet_hours_end');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('quiet_hours_end', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['quiet_hours_end'] = $quiet_hours_end;

        return $this;
    }

    /**
     * Gets check_in_method
     *
     * @return string|null
     */
    public function getCheckInMethod(): ?string
    {
        return $this->container['check_in_method'];
    }

    /**
     * Sets check_in_method
     *
     * @param string|null $check_in_method How the guest lets themselves in. Canonical storage only — distributing it to Airbnb is `PUT /v1/channels/airbnb/listings/{id}/details` with `check_in_option`.
     *
     * @return $this
     */
    public function setCheckInMethod(?string $check_in_method): static
    {
        if (is_null($check_in_method)) {
            array_push($this->openAPINullablesSetToNull, 'check_in_method');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('check_in_method', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['check_in_method'] = $check_in_method;

        return $this;
    }

    /**
     * Gets check_in_instruction
     *
     * @return string|null
     */
    public function getCheckInInstruction(): ?string
    {
        return $this->container['check_in_instruction'];
    }

    /**
     * Sets check_in_instruction
     *
     * @param string|null $check_in_instruction Instruction shown with the check-in method.
     *
     * @return $this
     */
    public function setCheckInInstruction(?string $check_in_instruction): static
    {
        if (is_null($check_in_instruction)) {
            array_push($this->openAPINullablesSetToNull, 'check_in_instruction');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('check_in_instruction', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['check_in_instruction'] = $check_in_instruction;

        return $this;
    }

    /**
     * Gets guest_safety_disclosures
     *
     * @return \Repull\Model\AirbnbSafetyDisclosure[]|null
     */
    public function getGuestSafetyDisclosures(): ?array
    {
        return $this->container['guest_safety_disclosures'];
    }

    /**
     * Sets guest_safety_disclosures
     *
     * @param \Repull\Model\AirbnbSafetyDisclosure[]|null $guest_safety_disclosures Guest-safety disclosures — exterior cameras, noise monitors, stairs, pets, an unfenced pool. FULL replacement of the canonical set: omit to leave untouched, send `[]` to clear. Canonical storage only — distributing them to Airbnb is `PUT /v1/channels/airbnb/listings/{id}/safety-disclosures`, which merges rather than replaces.
     *
     * @return $this
     */
    public function setGuestSafetyDisclosures(?array $guest_safety_disclosures): static
    {
        if (is_null($guest_safety_disclosures)) {
            array_push($this->openAPINullablesSetToNull, 'guest_safety_disclosures');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('guest_safety_disclosures', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['guest_safety_disclosures'] = $guest_safety_disclosures;

        return $this;
    }

    /**
     * Gets booking
     *
     * @return \Repull\Model\ListingContentUpdateRequestPoliciesBooking|null
     */
    public function getBooking(): ?\Repull\Model\ListingContentUpdateRequestPoliciesBooking
    {
        return $this->container['booking'];
    }

    /**
     * Sets booking
     *
     * @param \Repull\Model\ListingContentUpdateRequestPoliciesBooking|null $booking booking
     *
     * @return $this
     */
    public function setBooking(?\Repull\Model\ListingContentUpdateRequestPoliciesBooking $booking): static
    {
        if (is_null($booking)) {
            array_push($this->openAPINullablesSetToNull, 'booking');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('booking', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['booking'] = $booking;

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


