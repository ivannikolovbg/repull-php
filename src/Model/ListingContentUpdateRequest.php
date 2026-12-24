<?php
/**
 * ListingContentUpdateRequest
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
 * ListingContentUpdateRequest Class Doc Comment
 *
 * @description Canonical PMS-owned listing content. Every field is optional — this is a partial update, only the fields you send are written; absent fields are left untouched. This is a LOCAL write only: it does NOT push to Airbnb/Booking.com. Distribution is a separate explicit publish step. &#x60;photos&#x60; are ingested by URL and attached to the listing in order (full-replace by default, or append via &#x60;photosMode&#x60;).
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class ListingContentUpdateRequest implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'ListingContentUpdateRequest';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'locale' => 'string',
        'title' => 'string',
        'name' => 'string',
        'description' => 'string',
        'summary' => 'string',
        'space' => 'string',
        'guest_access' => 'string',
        'interaction_with_guests' => 'string',
        'neighborhood_overview' => 'string',
        'transit' => 'string',
        'notes' => 'string',
        'amenities' => '\Repull\Model\ListingContentUpdateRequestAmenities',
        'address' => '\Repull\Model\ListingContentUpdateRequestAddress',
        'details' => '\Repull\Model\ListingContentUpdateRequestDetails',
        'stay_rules' => '\Repull\Model\ListingContentUpdateRequestStayRules',
        'occupancy' => '\Repull\Model\ListingContentUpdateRequestOccupancy',
        'rooms' => '\Repull\Model\ListingContentUpdateRequestRoomsInner[]',
        'checkout_tasks' => '\Repull\Model\ListingContentUpdateRequestCheckoutTasksInner[]',
        'vrbo' => '\Repull\Model\ListingContentUpdateRequestVrbo',
        'pricing' => '\Repull\Model\ListingContentUpdateRequestPricing',
        'policies' => '\Repull\Model\ListingContentUpdateRequestPolicies',
        'checkin_guide' => '\Repull\Model\ListingContentUpdateRequestCheckinGuide',
        'permits' => '\Repull\Model\ListingContentUpdateRequestPermitsInner[]',
        'photos' => '\Repull\Model\ListingContentUpdateRequestPhotosInner[]',
        'photos_mode' => 'string'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'locale' => null,
        'title' => null,
        'name' => null,
        'description' => null,
        'summary' => null,
        'space' => null,
        'guest_access' => null,
        'interaction_with_guests' => null,
        'neighborhood_overview' => null,
        'transit' => null,
        'notes' => null,
        'amenities' => null,
        'address' => null,
        'details' => null,
        'stay_rules' => null,
        'occupancy' => null,
        'rooms' => null,
        'checkout_tasks' => null,
        'vrbo' => null,
        'pricing' => null,
        'policies' => null,
        'checkin_guide' => null,
        'permits' => null,
        'photos' => null,
        'photos_mode' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'locale' => false,
        'title' => true,
        'name' => true,
        'description' => true,
        'summary' => true,
        'space' => true,
        'guest_access' => true,
        'interaction_with_guests' => true,
        'neighborhood_overview' => true,
        'transit' => true,
        'notes' => true,
        'amenities' => false,
        'address' => false,
        'details' => false,
        'stay_rules' => false,
        'occupancy' => false,
        'rooms' => true,
        'checkout_tasks' => true,
        'vrbo' => true,
        'pricing' => false,
        'policies' => false,
        'checkin_guide' => false,
        'permits' => false,
        'photos' => false,
        'photos_mode' => false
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
        'locale' => 'locale',
        'title' => 'title',
        'name' => 'name',
        'description' => 'description',
        'summary' => 'summary',
        'space' => 'space',
        'guest_access' => 'guestAccess',
        'interaction_with_guests' => 'interactionWithGuests',
        'neighborhood_overview' => 'neighborhoodOverview',
        'transit' => 'transit',
        'notes' => 'notes',
        'amenities' => 'amenities',
        'address' => 'address',
        'details' => 'details',
        'stay_rules' => 'stayRules',
        'occupancy' => 'occupancy',
        'rooms' => 'rooms',
        'checkout_tasks' => 'checkoutTasks',
        'vrbo' => 'vrbo',
        'pricing' => 'pricing',
        'policies' => 'policies',
        'checkin_guide' => 'checkinGuide',
        'permits' => 'permits',
        'photos' => 'photos',
        'photos_mode' => 'photosMode'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'locale' => 'setLocale',
        'title' => 'setTitle',
        'name' => 'setName',
        'description' => 'setDescription',
        'summary' => 'setSummary',
        'space' => 'setSpace',
        'guest_access' => 'setGuestAccess',
        'interaction_with_guests' => 'setInteractionWithGuests',
        'neighborhood_overview' => 'setNeighborhoodOverview',
        'transit' => 'setTransit',
        'notes' => 'setNotes',
        'amenities' => 'setAmenities',
        'address' => 'setAddress',
        'details' => 'setDetails',
        'stay_rules' => 'setStayRules',
        'occupancy' => 'setOccupancy',
        'rooms' => 'setRooms',
        'checkout_tasks' => 'setCheckoutTasks',
        'vrbo' => 'setVrbo',
        'pricing' => 'setPricing',
        'policies' => 'setPolicies',
        'checkin_guide' => 'setCheckinGuide',
        'permits' => 'setPermits',
        'photos' => 'setPhotos',
        'photos_mode' => 'setPhotosMode'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'locale' => 'getLocale',
        'title' => 'getTitle',
        'name' => 'getName',
        'description' => 'getDescription',
        'summary' => 'getSummary',
        'space' => 'getSpace',
        'guest_access' => 'getGuestAccess',
        'interaction_with_guests' => 'getInteractionWithGuests',
        'neighborhood_overview' => 'getNeighborhoodOverview',
        'transit' => 'getTransit',
        'notes' => 'getNotes',
        'amenities' => 'getAmenities',
        'address' => 'getAddress',
        'details' => 'getDetails',
        'stay_rules' => 'getStayRules',
        'occupancy' => 'getOccupancy',
        'rooms' => 'getRooms',
        'checkout_tasks' => 'getCheckoutTasks',
        'vrbo' => 'getVrbo',
        'pricing' => 'getPricing',
        'policies' => 'getPolicies',
        'checkin_guide' => 'getCheckinGuide',
        'permits' => 'getPermits',
        'photos' => 'getPhotos',
        'photos_mode' => 'getPhotosMode'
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

    public const PHOTOS_MODE_REPLACE = 'replace';
    public const PHOTOS_MODE_APPEND = 'append';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getPhotosModeAllowableValues()
    {
        return [
            self::PHOTOS_MODE_REPLACE,
            self::PHOTOS_MODE_APPEND,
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
        $this->setIfExists('locale', $data ?? [], null);
        $this->setIfExists('title', $data ?? [], null);
        $this->setIfExists('name', $data ?? [], null);
        $this->setIfExists('description', $data ?? [], null);
        $this->setIfExists('summary', $data ?? [], null);
        $this->setIfExists('space', $data ?? [], null);
        $this->setIfExists('guest_access', $data ?? [], null);
        $this->setIfExists('interaction_with_guests', $data ?? [], null);
        $this->setIfExists('neighborhood_overview', $data ?? [], null);
        $this->setIfExists('transit', $data ?? [], null);
        $this->setIfExists('notes', $data ?? [], null);
        $this->setIfExists('amenities', $data ?? [], null);
        $this->setIfExists('address', $data ?? [], null);
        $this->setIfExists('details', $data ?? [], null);
        $this->setIfExists('stay_rules', $data ?? [], null);
        $this->setIfExists('occupancy', $data ?? [], null);
        $this->setIfExists('rooms', $data ?? [], null);
        $this->setIfExists('checkout_tasks', $data ?? [], null);
        $this->setIfExists('vrbo', $data ?? [], null);
        $this->setIfExists('pricing', $data ?? [], null);
        $this->setIfExists('policies', $data ?? [], null);
        $this->setIfExists('checkin_guide', $data ?? [], null);
        $this->setIfExists('permits', $data ?? [], null);
        $this->setIfExists('photos', $data ?? [], null);
        $this->setIfExists('photos_mode', $data ?? [], 'replace');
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

        $allowedValues = self::getPhotosModeAllowableValues();
        if (!is_null($this->container['photos_mode']) && !in_array($this->container['photos_mode'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'photos_mode', must be one of '%s'",
                $this->container['photos_mode'],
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
     * @param string|null $locale Which language the `title` / `description` / `summary` / `policies.houseRules` in THIS request are written in. Defaults to `en`. Canonical content is stored per locale — one row per (listing, locale) — so sending Italian copy with `locale: \"it\"` creates or updates the Italian row instead of overwriting the English one. Distribution of a non-primary locale to Airbnb is a separate call: `PUT /v1/channels/airbnb/listings/{id}/descriptions`.
     *
     * @return $this
     */
    public function setLocale(?string $locale): static
    {
        if (is_null($locale)) {
            throw new InvalidArgumentException('non-nullable locale cannot be null');
        }
        $this->container['locale'] = $locale;

        return $this;
    }

    /**
     * Gets title
     *
     * @return string|null
     */
    public function getTitle(): ?string
    {
        return $this->container['title'];
    }

    /**
     * Sets title
     *
     * @param string|null $title Guest-facing title. Written to the listing name, its public name (what Airbnb and Booking.com show) and the description row for `locale`.
     *
     * @return $this
     */
    public function setTitle(?string $title): static
    {
        if (is_null($title)) {
            array_push($this->openAPINullablesSetToNull, 'title');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('title', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['title'] = $title;

        return $this;
    }

    /**
     * Gets name
     *
     * @return string|null
     */
    public function getName(): ?string
    {
        return $this->container['name'];
    }

    /**
     * Sets name
     *
     * @param string|null $name Alias for `title`.
     *
     * @return $this
     */
    public function setName(?string $name): static
    {
        if (is_null($name)) {
            array_push($this->openAPINullablesSetToNull, 'name');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('name', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['name'] = $name;

        return $this;
    }

    /**
     * Gets description
     *
     * @return string|null
     */
    public function getDescription(): ?string
    {
        return $this->container['description'];
    }

    /**
     * Sets description
     *
     * @param string|null $description Long-form listing description.
     *
     * @return $this
     */
    public function setDescription(?string $description): static
    {
        if (is_null($description)) {
            array_push($this->openAPINullablesSetToNull, 'description');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('description', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['description'] = $description;

        return $this;
    }

    /**
     * Gets summary
     *
     * @return string|null
     */
    public function getSummary(): ?string
    {
        return $this->container['summary'];
    }

    /**
     * Sets summary
     *
     * @param string|null $summary Short summary / tagline.
     *
     * @return $this
     */
    public function setSummary(?string $summary): static
    {
        if (is_null($summary)) {
            array_push($this->openAPINullablesSetToNull, 'summary');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('summary', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['summary'] = $summary;

        return $this;
    }

    /**
     * Gets space
     *
     * @return string|null
     */
    public function getSpace(): ?string
    {
        return $this->container['space'];
    }

    /**
     * Sets space
     *
     * @param string|null $space About the property (\"Your property\" on Airbnb). Stored per `locale`.
     *
     * @return $this
     */
    public function setSpace(?string $space): static
    {
        if (is_null($space)) {
            array_push($this->openAPINullablesSetToNull, 'space');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('space', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['space'] = $space;

        return $this;
    }

    /**
     * Gets guest_access
     *
     * @return string|null
     */
    public function getGuestAccess(): ?string
    {
        return $this->container['guest_access'];
    }

    /**
     * Sets guest_access
     *
     * @param string|null $guest_access What guests can use (\"Guest access\" on Airbnb). Stored per `locale`.
     *
     * @return $this
     */
    public function setGuestAccess(?string $guest_access): static
    {
        if (is_null($guest_access)) {
            array_push($this->openAPINullablesSetToNull, 'guest_access');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('guest_access', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['guest_access'] = $guest_access;

        return $this;
    }

    /**
     * Gets interaction_with_guests
     *
     * @return string|null
     */
    public function getInteractionWithGuests(): ?string
    {
        return $this->container['interaction_with_guests'];
    }

    /**
     * Sets interaction_with_guests
     *
     * @param string|null $interaction_with_guests How you are in touch during the stay (\"Interaction with guests\" on Airbnb). Stored per `locale`.
     *
     * @return $this
     */
    public function setInteractionWithGuests(?string $interaction_with_guests): static
    {
        if (is_null($interaction_with_guests)) {
            array_push($this->openAPINullablesSetToNull, 'interaction_with_guests');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('interaction_with_guests', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['interaction_with_guests'] = $interaction_with_guests;

        return $this;
    }

    /**
     * Gets neighborhood_overview
     *
     * @return string|null
     */
    public function getNeighborhoodOverview(): ?string
    {
        return $this->container['neighborhood_overview'];
    }

    /**
     * Sets neighborhood_overview
     *
     * @param string|null $neighborhood_overview The neighbourhood. Stored per `locale`.
     *
     * @return $this
     */
    public function setNeighborhoodOverview(?string $neighborhood_overview): static
    {
        if (is_null($neighborhood_overview)) {
            array_push($this->openAPINullablesSetToNull, 'neighborhood_overview');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('neighborhood_overview', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['neighborhood_overview'] = $neighborhood_overview;

        return $this;
    }

    /**
     * Gets transit
     *
     * @return string|null
     */
    public function getTransit(): ?string
    {
        return $this->container['transit'];
    }

    /**
     * Sets transit
     *
     * @param string|null $transit Getting around. Stored per `locale`.
     *
     * @return $this
     */
    public function setTransit(?string $transit): static
    {
        if (is_null($transit)) {
            array_push($this->openAPINullablesSetToNull, 'transit');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('transit', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['transit'] = $transit;

        return $this;
    }

    /**
     * Gets notes
     *
     * @return string|null
     */
    public function getNotes(): ?string
    {
        return $this->container['notes'];
    }

    /**
     * Sets notes
     *
     * @param string|null $notes Other things to note. Stored per `locale`.
     *
     * @return $this
     */
    public function setNotes(?string $notes): static
    {
        if (is_null($notes)) {
            array_push($this->openAPINullablesSetToNull, 'notes');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('notes', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['notes'] = $notes;

        return $this;
    }

    /**
     * Gets amenities
     *
     * @return \Repull\Model\ListingContentUpdateRequestAmenities|null
     */
    public function getAmenities(): ?\Repull\Model\ListingContentUpdateRequestAmenities
    {
        return $this->container['amenities'];
    }

    /**
     * Sets amenities
     *
     * @param \Repull\Model\ListingContentUpdateRequestAmenities|null $amenities amenities
     *
     * @return $this
     */
    public function setAmenities(?\Repull\Model\ListingContentUpdateRequestAmenities $amenities): static
    {
        if (is_null($amenities)) {
            throw new InvalidArgumentException('non-nullable amenities cannot be null');
        }
        $this->container['amenities'] = $amenities;

        return $this;
    }

    /**
     * Gets address
     *
     * @return \Repull\Model\ListingContentUpdateRequestAddress|null
     */
    public function getAddress(): ?\Repull\Model\ListingContentUpdateRequestAddress
    {
        return $this->container['address'];
    }

    /**
     * Sets address
     *
     * @param \Repull\Model\ListingContentUpdateRequestAddress|null $address address
     *
     * @return $this
     */
    public function setAddress(?\Repull\Model\ListingContentUpdateRequestAddress $address): static
    {
        if (is_null($address)) {
            throw new InvalidArgumentException('non-nullable address cannot be null');
        }
        $this->container['address'] = $address;

        return $this;
    }

    /**
     * Gets details
     *
     * @return \Repull\Model\ListingContentUpdateRequestDetails|null
     */
    public function getDetails(): ?\Repull\Model\ListingContentUpdateRequestDetails
    {
        return $this->container['details'];
    }

    /**
     * Sets details
     *
     * @param \Repull\Model\ListingContentUpdateRequestDetails|null $details details
     *
     * @return $this
     */
    public function setDetails(?\Repull\Model\ListingContentUpdateRequestDetails $details): static
    {
        if (is_null($details)) {
            throw new InvalidArgumentException('non-nullable details cannot be null');
        }
        $this->container['details'] = $details;

        return $this;
    }

    /**
     * Gets stay_rules
     *
     * @return \Repull\Model\ListingContentUpdateRequestStayRules|null
     */
    public function getStayRules(): ?\Repull\Model\ListingContentUpdateRequestStayRules
    {
        return $this->container['stay_rules'];
    }

    /**
     * Sets stay_rules
     *
     * @param \Repull\Model\ListingContentUpdateRequestStayRules|null $stay_rules stay_rules
     *
     * @return $this
     */
    public function setStayRules(?\Repull\Model\ListingContentUpdateRequestStayRules $stay_rules): static
    {
        if (is_null($stay_rules)) {
            throw new InvalidArgumentException('non-nullable stay_rules cannot be null');
        }
        $this->container['stay_rules'] = $stay_rules;

        return $this;
    }

    /**
     * Gets occupancy
     *
     * @return \Repull\Model\ListingContentUpdateRequestOccupancy|null
     */
    public function getOccupancy(): ?\Repull\Model\ListingContentUpdateRequestOccupancy
    {
        return $this->container['occupancy'];
    }

    /**
     * Sets occupancy
     *
     * @param \Repull\Model\ListingContentUpdateRequestOccupancy|null $occupancy occupancy
     *
     * @return $this
     */
    public function setOccupancy(?\Repull\Model\ListingContentUpdateRequestOccupancy $occupancy): static
    {
        if (is_null($occupancy)) {
            throw new InvalidArgumentException('non-nullable occupancy cannot be null');
        }
        $this->container['occupancy'] = $occupancy;

        return $this;
    }

    /**
     * Gets rooms
     *
     * @return \Repull\Model\ListingContentUpdateRequestRoomsInner[]|null
     */
    public function getRooms(): ?array
    {
        return $this->container['rooms'];
    }

    /**
     * Sets rooms
     *
     * @param \Repull\Model\ListingContentUpdateRequestRoomsInner[]|null $rooms The listing's rooms and the beds in each — what Airbnb shows as the sleeping arrangements and needs before a listing can go live. FULL replacement: the rooms you send become the whole set. Omit to leave rooms untouched; send `[]` to clear them.  Every entry is checked before anything is written, so a bad entry refuses the whole request with `422 invalid_params` naming it (e.g. `rooms[1].beds[0].quantity`) — a listing is never left with half its rooms.  Values use Airbnb's vocabulary, which Booking.com room mapping also reads. This is a local write; publish to send it to a channel.
     *
     * @return $this
     */
    public function setRooms(?array $rooms): static
    {
        if (is_null($rooms)) {
            array_push($this->openAPINullablesSetToNull, 'rooms');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('rooms', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['rooms'] = $rooms;

        return $this;
    }

    /**
     * Gets checkout_tasks
     *
     * @return \Repull\Model\ListingContentUpdateRequestCheckoutTasksInner[]|null
     */
    public function getCheckoutTasks(): ?array
    {
        return $this->container['checkout_tasks'];
    }

    /**
     * Sets checkout_tasks
     *
     * @param \Repull\Model\ListingContentUpdateRequestCheckoutTasksInner[]|null $checkout_tasks What the guest is asked to do before leaving. FULL replacement: omit to leave untouched; send `[]` to clear. An unknown `taskType` refuses the whole request with `422 invalid_params`.  Published to Airbnb, which is the only channel with checkout tasks. Airbnb accepts them only from partner apps it has certified for the feature; until then the publish result reports Airbnb's own refusal for this section and every other section still lands.
     *
     * @return $this
     */
    public function setCheckoutTasks(?array $checkout_tasks): static
    {
        if (is_null($checkout_tasks)) {
            array_push($this->openAPINullablesSetToNull, 'checkout_tasks');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('checkout_tasks', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['checkout_tasks'] = $checkout_tasks;

        return $this;
    }

    /**
     * Gets vrbo
     *
     * @return \Repull\Model\ListingContentUpdateRequestVrbo|null
     */
    public function getVrbo(): ?\Repull\Model\ListingContentUpdateRequestVrbo
    {
        return $this->container['vrbo'];
    }

    /**
     * Sets vrbo
     *
     * @param \Repull\Model\ListingContentUpdateRequestVrbo|null $vrbo vrbo
     *
     * @return $this
     */
    public function setVrbo(?\Repull\Model\ListingContentUpdateRequestVrbo $vrbo): static
    {
        if (is_null($vrbo)) {
            array_push($this->openAPINullablesSetToNull, 'vrbo');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('vrbo', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['vrbo'] = $vrbo;

        return $this;
    }

    /**
     * Gets pricing
     *
     * @return \Repull\Model\ListingContentUpdateRequestPricing|null
     */
    public function getPricing(): ?\Repull\Model\ListingContentUpdateRequestPricing
    {
        return $this->container['pricing'];
    }

    /**
     * Sets pricing
     *
     * @param \Repull\Model\ListingContentUpdateRequestPricing|null $pricing pricing
     *
     * @return $this
     */
    public function setPricing(?\Repull\Model\ListingContentUpdateRequestPricing $pricing): static
    {
        if (is_null($pricing)) {
            throw new InvalidArgumentException('non-nullable pricing cannot be null');
        }
        $this->container['pricing'] = $pricing;

        return $this;
    }

    /**
     * Gets policies
     *
     * @return \Repull\Model\ListingContentUpdateRequestPolicies|null
     */
    public function getPolicies(): ?\Repull\Model\ListingContentUpdateRequestPolicies
    {
        return $this->container['policies'];
    }

    /**
     * Sets policies
     *
     * @param \Repull\Model\ListingContentUpdateRequestPolicies|null $policies policies
     *
     * @return $this
     */
    public function setPolicies(?\Repull\Model\ListingContentUpdateRequestPolicies $policies): static
    {
        if (is_null($policies)) {
            throw new InvalidArgumentException('non-nullable policies cannot be null');
        }
        $this->container['policies'] = $policies;

        return $this;
    }

    /**
     * Gets checkin_guide
     *
     * @return \Repull\Model\ListingContentUpdateRequestCheckinGuide|null
     */
    public function getCheckinGuide(): ?\Repull\Model\ListingContentUpdateRequestCheckinGuide
    {
        return $this->container['checkin_guide'];
    }

    /**
     * Sets checkin_guide
     *
     * @param \Repull\Model\ListingContentUpdateRequestCheckinGuide|null $checkin_guide checkin_guide
     *
     * @return $this
     */
    public function setCheckinGuide(?\Repull\Model\ListingContentUpdateRequestCheckinGuide $checkin_guide): static
    {
        if (is_null($checkin_guide)) {
            throw new InvalidArgumentException('non-nullable checkin_guide cannot be null');
        }
        $this->container['checkin_guide'] = $checkin_guide;

        return $this;
    }

    /**
     * Gets permits
     *
     * @return \Repull\Model\ListingContentUpdateRequestPermitsInner[]|null
     */
    public function getPermits(): ?array
    {
        return $this->container['permits'];
    }

    /**
     * Sets permits
     *
     * @param \Repull\Model\ListingContentUpdateRequestPermitsInner[]|null $permits Permit, licence or registration numbers. FULL replacement: omit to leave them, send `[]` to clear. Each one is in force: Booking.com gets the numbers as the property licence; Airbnb updates the number on the registration it already has for that `regulatoryBody`.
     *
     * @return $this
     */
    public function setPermits(?array $permits): static
    {
        if (is_null($permits)) {
            throw new InvalidArgumentException('non-nullable permits cannot be null');
        }
        $this->container['permits'] = $permits;

        return $this;
    }

    /**
     * Gets photos
     *
     * @return \Repull\Model\ListingContentUpdateRequestPhotosInner[]|null
     */
    public function getPhotos(): ?array
    {
        return $this->container['photos'];
    }

    /**
     * Sets photos
     *
     * @param \Repull\Model\ListingContentUpdateRequestPhotosInner[]|null $photos Photo set — full replacement by default (pass `photosMode: \"append\"` to add after existing photos, or `[]` to clear; omit to leave untouched). Each entry is a hosted image URL (string) or a structured ref. URL-ingest only: the URL is persisted and attached to the listing in order — the OTA push downloads it at publish time. Binary/multipart upload is a follow-up. A non-empty array with no valid http(s) URL is reported in `deferred` (existing photos left untouched).
     *
     * @return $this
     */
    public function setPhotos(?array $photos): static
    {
        if (is_null($photos)) {
            throw new InvalidArgumentException('non-nullable photos cannot be null');
        }
        $this->container['photos'] = $photos;

        return $this;
    }

    /**
     * Gets photos_mode
     *
     * @return string|null
     */
    public function getPhotosMode(): ?string
    {
        return $this->container['photos_mode'];
    }

    /**
     * Sets photos_mode
     *
     * @param string|null $photos_mode How `photos` is applied: `replace` (full replacement of the photo set) or `append` (add after the existing photos). Ignored when `photos` is absent.
     *
     * @return $this
     */
    public function setPhotosMode(?string $photos_mode): static
    {
        if (is_null($photos_mode)) {
            throw new InvalidArgumentException('non-nullable photos_mode cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['photos_mode'] = $photos_mode;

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


