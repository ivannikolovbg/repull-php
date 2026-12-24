<?php
/**
 * CreateConnectSessionRequest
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
 * CreateConnectSessionRequest Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class CreateConnectSessionRequest implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'createConnectSession_request';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'redirect_url' => 'string',
        'state' => 'string',
        'reservation_history_months' => 'int',
        'mapping' => 'string',
        'access_type' => 'string',
        'allowed_providers' => 'string[]',
        'include_request_only' => 'bool',
        'locale' => 'string',
        'purpose' => 'string',
        'workspace' => '\Repull\Model\CreateConnectSessionRequestWorkspace',
        'copy' => '\Repull\Model\CreateConnectSessionRequestCopy',
        'scope' => 'string[]'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'redirect_url' => 'uri',
        'state' => null,
        'reservation_history_months' => null,
        'mapping' => null,
        'access_type' => null,
        'allowed_providers' => null,
        'include_request_only' => null,
        'locale' => null,
        'purpose' => null,
        'workspace' => null,
        'copy' => null,
        'scope' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'redirect_url' => false,
        'state' => true,
        'reservation_history_months' => false,
        'mapping' => false,
        'access_type' => false,
        'allowed_providers' => true,
        'include_request_only' => false,
        'locale' => true,
        'purpose' => false,
        'workspace' => false,
        'copy' => false,
        'scope' => false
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
        'redirect_url' => 'redirectUrl',
        'state' => 'state',
        'reservation_history_months' => 'reservationHistoryMonths',
        'mapping' => 'mapping',
        'access_type' => 'accessType',
        'allowed_providers' => 'allowedProviders',
        'include_request_only' => 'includeRequestOnly',
        'locale' => 'locale',
        'purpose' => 'purpose',
        'workspace' => 'workspace',
        'copy' => 'copy',
        'scope' => 'scope'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'redirect_url' => 'setRedirectUrl',
        'state' => 'setState',
        'reservation_history_months' => 'setReservationHistoryMonths',
        'mapping' => 'setMapping',
        'access_type' => 'setAccessType',
        'allowed_providers' => 'setAllowedProviders',
        'include_request_only' => 'setIncludeRequestOnly',
        'locale' => 'setLocale',
        'purpose' => 'setPurpose',
        'workspace' => 'setWorkspace',
        'copy' => 'setCopy',
        'scope' => 'setScope'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'redirect_url' => 'getRedirectUrl',
        'state' => 'getState',
        'reservation_history_months' => 'getReservationHistoryMonths',
        'mapping' => 'getMapping',
        'access_type' => 'getAccessType',
        'allowed_providers' => 'getAllowedProviders',
        'include_request_only' => 'getIncludeRequestOnly',
        'locale' => 'getLocale',
        'purpose' => 'getPurpose',
        'workspace' => 'getWorkspace',
        'copy' => 'getCopy',
        'scope' => 'getScope'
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

    public const MAPPING_HOSTED = 'hosted';
    public const MAPPING_API = 'api';
    public const ACCESS_TYPE_FULL_ACCESS = 'full_access';
    public const ACCESS_TYPE_MESSAGING = 'messaging';
    public const ACCESS_TYPE_READ_ONLY = 'read_only';
    public const PURPOSE_CONNECT = 'connect';
    public const PURPOSE_MIGRATE = 'migrate';
    public const SCOPE_LISTINGS = 'listings';
    public const SCOPE_PHOTOS = 'photos';
    public const SCOPE_AMENITIES = 'amenities';
    public const SCOPE_ROOMS = 'rooms';
    public const SCOPE_HOUSE_RULES = 'houseRules';
    public const SCOPE_FEES = 'fees';
    public const SCOPE_TAXES = 'taxes';
    public const SCOPE_OWNERS = 'owners';
    public const SCOPE_GUESTS = 'guests';
    public const SCOPE_RESERVATIONS = 'reservations';
    public const SCOPE_PAYMENTS = 'payments';
    public const SCOPE_CONVERSATIONS = 'conversations';
    public const SCOPE_CALENDAR = 'calendar';
    public const SCOPE_RATES = 'rates';
    public const SCOPE_CHANNEL_IDS = 'channelIds';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getMappingAllowableValues()
    {
        return [
            self::MAPPING_HOSTED,
            self::MAPPING_API,
        ];
    }

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getAccessTypeAllowableValues()
    {
        return [
            self::ACCESS_TYPE_FULL_ACCESS,
            self::ACCESS_TYPE_MESSAGING,
            self::ACCESS_TYPE_READ_ONLY,
        ];
    }

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getPurposeAllowableValues()
    {
        return [
            self::PURPOSE_CONNECT,
            self::PURPOSE_MIGRATE,
        ];
    }

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getScopeAllowableValues()
    {
        return [
            self::SCOPE_LISTINGS,
            self::SCOPE_PHOTOS,
            self::SCOPE_AMENITIES,
            self::SCOPE_ROOMS,
            self::SCOPE_HOUSE_RULES,
            self::SCOPE_FEES,
            self::SCOPE_TAXES,
            self::SCOPE_OWNERS,
            self::SCOPE_GUESTS,
            self::SCOPE_RESERVATIONS,
            self::SCOPE_PAYMENTS,
            self::SCOPE_CONVERSATIONS,
            self::SCOPE_CALENDAR,
            self::SCOPE_RATES,
            self::SCOPE_CHANNEL_IDS,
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
        $this->setIfExists('redirect_url', $data ?? [], null);
        $this->setIfExists('state', $data ?? [], null);
        $this->setIfExists('reservation_history_months', $data ?? [], null);
        $this->setIfExists('mapping', $data ?? [], 'hosted');
        $this->setIfExists('access_type', $data ?? [], null);
        $this->setIfExists('allowed_providers', $data ?? [], null);
        $this->setIfExists('include_request_only', $data ?? [], false);
        $this->setIfExists('locale', $data ?? [], null);
        $this->setIfExists('purpose', $data ?? [], 'connect');
        $this->setIfExists('workspace', $data ?? [], null);
        $this->setIfExists('copy', $data ?? [], null);
        $this->setIfExists('scope', $data ?? [], null);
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

        if ($this->container['redirect_url'] === null) {
            $invalidProperties[] = "'redirect_url' can't be null";
        }
        if (!is_null($this->container['reservation_history_months']) && ($this->container['reservation_history_months'] > 60)) {
            $invalidProperties[] = "invalid value for 'reservation_history_months', must be smaller than or equal to 60.";
        }

        if (!is_null($this->container['reservation_history_months']) && ($this->container['reservation_history_months'] < 1)) {
            $invalidProperties[] = "invalid value for 'reservation_history_months', must be bigger than or equal to 1.";
        }

        $allowedValues = self::getMappingAllowableValues();
        if (!is_null($this->container['mapping']) && !in_array($this->container['mapping'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'mapping', must be one of '%s'",
                $this->container['mapping'],
                implode("', '", $allowedValues)
            );
        }

        $allowedValues = self::getAccessTypeAllowableValues();
        if (!is_null($this->container['access_type']) && !in_array($this->container['access_type'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'access_type', must be one of '%s'",
                $this->container['access_type'],
                implode("', '", $allowedValues)
            );
        }

        $allowedValues = self::getPurposeAllowableValues();
        if (!is_null($this->container['purpose']) && !in_array($this->container['purpose'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'purpose', must be one of '%s'",
                $this->container['purpose'],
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
     * Gets redirect_url
     *
     * @return string
     */
    public function getRedirectUrl(): string
    {
        return $this->container['redirect_url'];
    }

    /**
     * Sets redirect_url
     *
     * @param string $redirect_url Where to send the user after they finish (or cancel). Every return to it carries `status` (`connected`, `cancelled`, `error` with a `code`, `expired`, `pending` when the host chose to finish later, or `requested` for a request-only PMS), `sessionId` (the id this call returns) and `state` when you sent one; a connected return adds `connectionId` and `externalAccountId` (and `hostId` for Airbnb). Your existing query string is kept.
     *
     * @return $this
     */
    public function setRedirectUrl(string $redirect_url): static
    {
        if (is_null($redirect_url)) {
            throw new InvalidArgumentException('non-nullable redirect_url cannot be null');
        }
        $this->container['redirect_url'] = $redirect_url;

        return $this;
    }

    /**
     * Gets state
     *
     * @return string|null
     */
    public function getState(): ?string
    {
        return $this->container['state'];
    }

    /**
     * Sets state
     *
     * @param string|null $state Your own correlation token, e.g. your user id (at most 500 characters). Echoed in this response, on every redirect back (`&state=`, whatever the outcome), in the popup message, and in the `connect.session.completed` webhook. Without it, match the return by `sessionId`.
     *
     * @return $this
     */
    public function setState(?string $state): static
    {
        if (is_null($state)) {
            array_push($this->openAPINullablesSetToNull, 'state');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('state', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['state'] = $state;

        return $this;
    }

    /**
     * Gets reservation_history_months
     *
     * @return int|null
     */
    public function getReservationHistoryMonths(): ?int
    {
        return $this->container['reservation_history_months'];
    }

    /**
     * Sets reservation_history_months
     *
     * @param int|null $reservation_history_months Airbnb — how many months of past reservations the first import pulls (1–60). Omit it for the default window. Upcoming stays are always imported. A wider window takes longer to import, because every extra month is more stays to fetch.
     *
     * @return $this
     */
    public function setReservationHistoryMonths(?int $reservation_history_months): static
    {
        if (is_null($reservation_history_months)) {
            throw new InvalidArgumentException('non-nullable reservation_history_months cannot be null');
        }

        if (($reservation_history_months > 60)) {
            throw new InvalidArgumentException('invalid value for $reservation_history_months when calling CreateConnectSessionRequest., must be smaller than or equal to 60.');
        }
        if (($reservation_history_months < 1)) {
            throw new InvalidArgumentException('invalid value for $reservation_history_months when calling CreateConnectSessionRequest., must be bigger than or equal to 1.');
        }

        $this->container['reservation_history_months'] = $reservation_history_months;

        return $this;
    }

    /**
     * Gets mapping
     *
     * @return string|null
     */
    public function getMapping(): ?string
    {
        return $this->container['mapping'];
    }

    /**
     * Sets mapping
     *
     * @param string|null $mapping Where the channel's units get linked to listings. `hosted` (default): after a Vrbo or Booking.com Extranet sign-in, Connect shows a mapping step and returns to `redirectUrl` when it's confirmed. `api`: Connect skips that step and finishes right after sign-in. The connection reaches you in the `connect.session.completed` webhook, the popup message and the redirect (`externalAccountId` + `connectionId`): `externalAccountId` is the Vrbo account id or the Booking.com account id, `connectionId` our connection record; its handle is `vrbo:{externalAccountId}` or `booking_extranet:{externalAccountId}`; you list the units with `GET /v1/connections/{id}/units` and link them with `POST /v1/connections/{id}/mappings`. Nothing is imported until you post the mappings. Other providers ignore it.
     *
     * @return $this
     */
    public function setMapping(?string $mapping): static
    {
        if (is_null($mapping)) {
            throw new InvalidArgumentException('non-nullable mapping cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['mapping'] = $mapping;

        return $this;
    }

    /**
     * Gets access_type
     *
     * @return string|null
     */
    public function getAccessType(): ?string
    {
        return $this->container['access_type'];
    }

    /**
     * Sets access_type
     *
     * @param string|null $access_type What the connection may do. Airbnb: the OAuth scope tier. Vrbo: `messaging` (or `read_only`) imports bookings and messages and never pushes the calendar; `full_access` also pushes prices and availability. Setting it locks the choice; omit it to let the host choose on the hosted page (default `full_access`).
     *
     * @return $this
     */
    public function setAccessType(?string $access_type): static
    {
        if (is_null($access_type)) {
            throw new InvalidArgumentException('non-nullable access_type cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['access_type'] = $access_type;

        return $this;
    }

    /**
     * Gets allowed_providers
     *
     * @return string[]|null
     */
    public function getAllowedProviders(): ?array
    {
        return $this->container['allowed_providers'];
    }

    /**
     * Sets allowed_providers
     *
     * @param string[]|null $allowed_providers Optional whitelist of provider IDs the picker should expose. Omit to show every channel in the registry.
     *
     * @return $this
     */
    public function setAllowedProviders(?array $allowed_providers): static
    {
        if (is_null($allowed_providers)) {
            array_push($this->openAPINullablesSetToNull, 'allowed_providers');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('allowed_providers', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['allowed_providers'] = $allowed_providers;

        return $this;
    }

    /**
     * Gets include_request_only
     *
     * @return bool|null
     */
    public function getIncludeRequestOnly(): ?bool
    {
        return $this->container['include_request_only'];
    }

    /**
     * Sets include_request_only
     *
     * @param bool|null $include_request_only Also list PMSes Repull doesn't connect yet (`status: request-only` in `GET /v1/connect/providers?includeRequestOnly=true`), plus an Other PMS card. Picking one opens a form that collects the host's contact and access details for the Repull team and ends with \"A team member will contact you\". No connection is made: the redirect carries `status=requested&provider=<id>`, and no `connect.session.completed` webhook fires. Naming a request-only id in `allowedProviders` offers it without this flag.
     *
     * @return $this
     */
    public function setIncludeRequestOnly(?bool $include_request_only): static
    {
        if (is_null($include_request_only)) {
            throw new InvalidArgumentException('non-nullable include_request_only cannot be null');
        }
        $this->container['include_request_only'] = $include_request_only;

        return $this;
    }

    /**
     * Gets locale
     *
     * @return string|null
     */
    public function getLocale(): ?string
    {
        return $this->container['locale'];
    }

    /**
     * Sets locale
     *
     * @param string|null $locale Optional UI language for the hosted Connect pages. Accepts any supported locale code (currently `en`, `fr`, `de`, `es`, `it`, `nl`, `pt`, `pl`, `vi`, `id`, `th`, `zh`, `ja`, `he`; `he` renders right to left). When set it pins the language for the whole flow, overriding the workspace `default_language`. Unknown codes are ignored and the page falls back to the workspace default, then `Accept-Language`, then `en`. The end user can still override per-visit with a `?locale=` query param on the hosted page.
     *
     * @return $this
     */
    public function setLocale(?string $locale): static
    {
        if (is_null($locale)) {
            array_push($this->openAPINullablesSetToNull, 'locale');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('locale', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['locale'] = $locale;

        return $this;
    }

    /**
     * Gets purpose
     *
     * @return string|null
     */
    public function getPurpose(): ?string
    {
        return $this->container['purpose'];
    }

    /**
     * Sets purpose
     *
     * @param string|null $purpose `migrate` starts a Repull Migrate session: the property manager connects their current PMS (or channel) and their data is copied into a new workspace of theirs, which you read with `X-Workspace-Id`. The hosted pages use migration wording, and after connecting they show the import's progress.
     *
     * @return $this
     */
    public function setPurpose(?string $purpose): static
    {
        if (is_null($purpose)) {
            throw new InvalidArgumentException('non-nullable purpose cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['purpose'] = $purpose;

        return $this;
    }

    /**
     * Gets workspace
     *
     * @return \Repull\Model\CreateConnectSessionRequestWorkspace|null
     */
    public function getWorkspace(): ?\Repull\Model\CreateConnectSessionRequestWorkspace
    {
        return $this->container['workspace'];
    }

    /**
     * Sets workspace
     *
     * @param \Repull\Model\CreateConnectSessionRequestWorkspace|null $workspace workspace
     *
     * @return $this
     */
    public function setWorkspace(?\Repull\Model\CreateConnectSessionRequestWorkspace $workspace): static
    {
        if (is_null($workspace)) {
            throw new InvalidArgumentException('non-nullable workspace cannot be null');
        }
        $this->container['workspace'] = $workspace;

        return $this;
    }

    /**
     * Gets copy
     *
     * @return \Repull\Model\CreateConnectSessionRequestCopy|null
     */
    public function getCopy(): ?\Repull\Model\CreateConnectSessionRequestCopy
    {
        return $this->container['copy'];
    }

    /**
     * Sets copy
     *
     * @param \Repull\Model\CreateConnectSessionRequestCopy|null $copy copy
     *
     * @return $this
     */
    public function setCopy(?\Repull\Model\CreateConnectSessionRequestCopy $copy): static
    {
        if (is_null($copy)) {
            throw new InvalidArgumentException('non-nullable copy cannot be null');
        }
        $this->container['copy'] = $copy;

        return $this;
    }

    /**
     * Gets scope
     *
     * @return string[]|null
     */
    public function getScope(): ?array
    {
        return $this->container['scope'];
    }

    /**
     * Sets scope
     *
     * @param string[]|null $scope Migrate only — what you want brought across, listed to the property manager before they connect.
     *
     * @return $this
     */
    public function setScope(?array $scope): static
    {
        if (is_null($scope)) {
            throw new InvalidArgumentException('non-nullable scope cannot be null');
        }
        $allowedValues = self::getScopeAllowableValues();
        if (array_diff($scope, $allowedValues)) {
            throw new InvalidArgumentException(
                sprintf(
                    "Invalid value for 'scope', must be one of '%s'",
                    implode("', '", $allowedValues)
                )
            );
        }
        $this->container['scope'] = $scope;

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


