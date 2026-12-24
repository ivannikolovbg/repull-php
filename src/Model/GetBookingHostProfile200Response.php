<?php
/**
 * GetBookingHostProfile200Response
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
 * GetBookingHostProfile200Response Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class GetBookingHostProfile200Response implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'get_booking_host_profile_200_response';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'listing_id' => 'string',
        'hotel_id' => 'string',
        'other_hotel_ids' => 'string[]',
        'profile_exists' => 'bool',
        'name_or_company' => 'string',
        'is_company_profile' => 'bool',
        'host_location' => 'string',
        'built_date' => '\DateTime',
        'renovated_date' => '\DateTime',
        'renting_since' => '\DateTime',
        'photo_url' => 'string',
        'languages_spoken' => 'string[]',
        'messages' => '\Repull\Model\BookingHostMessages',
        'import_notice' => '\Repull\Model\ImportNotice'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'listing_id' => null,
        'hotel_id' => null,
        'other_hotel_ids' => null,
        'profile_exists' => null,
        'name_or_company' => null,
        'is_company_profile' => null,
        'host_location' => null,
        'built_date' => 'date',
        'renovated_date' => 'date',
        'renting_since' => 'date',
        'photo_url' => null,
        'languages_spoken' => null,
        'messages' => null,
        'import_notice' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'listing_id' => false,
        'hotel_id' => false,
        'other_hotel_ids' => false,
        'profile_exists' => false,
        'name_or_company' => true,
        'is_company_profile' => true,
        'host_location' => true,
        'built_date' => true,
        'renovated_date' => true,
        'renting_since' => true,
        'photo_url' => true,
        'languages_spoken' => false,
        'messages' => false,
        'import_notice' => false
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
        'listing_id' => 'listingId',
        'hotel_id' => 'hotelId',
        'other_hotel_ids' => 'otherHotelIds',
        'profile_exists' => 'profileExists',
        'name_or_company' => 'nameOrCompany',
        'is_company_profile' => 'isCompanyProfile',
        'host_location' => 'hostLocation',
        'built_date' => 'builtDate',
        'renovated_date' => 'renovatedDate',
        'renting_since' => 'rentingSince',
        'photo_url' => 'photoUrl',
        'languages_spoken' => 'languagesSpoken',
        'messages' => 'messages',
        'import_notice' => 'importNotice'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'listing_id' => 'setListingId',
        'hotel_id' => 'setHotelId',
        'other_hotel_ids' => 'setOtherHotelIds',
        'profile_exists' => 'setProfileExists',
        'name_or_company' => 'setNameOrCompany',
        'is_company_profile' => 'setIsCompanyProfile',
        'host_location' => 'setHostLocation',
        'built_date' => 'setBuiltDate',
        'renovated_date' => 'setRenovatedDate',
        'renting_since' => 'setRentingSince',
        'photo_url' => 'setPhotoUrl',
        'languages_spoken' => 'setLanguagesSpoken',
        'messages' => 'setMessages',
        'import_notice' => 'setImportNotice'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'listing_id' => 'getListingId',
        'hotel_id' => 'getHotelId',
        'other_hotel_ids' => 'getOtherHotelIds',
        'profile_exists' => 'getProfileExists',
        'name_or_company' => 'getNameOrCompany',
        'is_company_profile' => 'getIsCompanyProfile',
        'host_location' => 'getHostLocation',
        'built_date' => 'getBuiltDate',
        'renovated_date' => 'getRenovatedDate',
        'renting_since' => 'getRentingSince',
        'photo_url' => 'getPhotoUrl',
        'languages_spoken' => 'getLanguagesSpoken',
        'messages' => 'getMessages',
        'import_notice' => 'getImportNotice'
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

    public const HOST_LOCATION_ONSITE = 'onsite';
    public const HOST_LOCATION_OFFSITE = 'offsite';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getHostLocationAllowableValues()
    {
        return [
            self::HOST_LOCATION_ONSITE,
            self::HOST_LOCATION_OFFSITE,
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
        $this->setIfExists('listing_id', $data ?? [], null);
        $this->setIfExists('hotel_id', $data ?? [], null);
        $this->setIfExists('other_hotel_ids', $data ?? [], null);
        $this->setIfExists('profile_exists', $data ?? [], null);
        $this->setIfExists('name_or_company', $data ?? [], null);
        $this->setIfExists('is_company_profile', $data ?? [], null);
        $this->setIfExists('host_location', $data ?? [], null);
        $this->setIfExists('built_date', $data ?? [], null);
        $this->setIfExists('renovated_date', $data ?? [], null);
        $this->setIfExists('renting_since', $data ?? [], null);
        $this->setIfExists('photo_url', $data ?? [], null);
        $this->setIfExists('languages_spoken', $data ?? [], null);
        $this->setIfExists('messages', $data ?? [], null);
        $this->setIfExists('import_notice', $data ?? [], null);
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

        $allowedValues = self::getHostLocationAllowableValues();
        if (!is_null($this->container['host_location']) && !in_array($this->container['host_location'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'host_location', must be one of '%s'",
                $this->container['host_location'],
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
     * Gets listing_id
     *
     * @return string|null
     */
    public function getListingId(): ?string
    {
        return $this->container['listing_id'];
    }

    /**
     * Sets listing_id
     *
     * @param string|null $listing_id Repull listing id echoed back.
     *
     * @return $this
     */
    public function setListingId(?string $listing_id): static
    {
        if (is_null($listing_id)) {
            throw new InvalidArgumentException('non-nullable listing_id cannot be null');
        }
        $this->container['listing_id'] = $listing_id;

        return $this;
    }

    /**
     * Gets hotel_id
     *
     * @return string|null
     */
    public function getHotelId(): ?string
    {
        return $this->container['hotel_id'];
    }

    /**
     * Sets hotel_id
     *
     * @param string|null $hotel_id Booking.com hotel id of the property.
     *
     * @return $this
     */
    public function setHotelId(?string $hotel_id): static
    {
        if (is_null($hotel_id)) {
            throw new InvalidArgumentException('non-nullable hotel_id cannot be null');
        }
        $this->container['hotel_id'] = $hotel_id;

        return $this;
    }

    /**
     * Gets other_hotel_ids
     *
     * @return string[]|null
     */
    public function getOtherHotelIds(): ?array
    {
        return $this->container['other_hotel_ids'];
    }

    /**
     * Sets other_hotel_ids
     *
     * @param string[]|null $other_hotel_ids Other Booking.com properties this listing is published under (pass one as `?hotel_id=`).
     *
     * @return $this
     */
    public function setOtherHotelIds(?array $other_hotel_ids): static
    {
        if (is_null($other_hotel_ids)) {
            throw new InvalidArgumentException('non-nullable other_hotel_ids cannot be null');
        }
        $this->container['other_hotel_ids'] = $other_hotel_ids;

        return $this;
    }

    /**
     * Gets profile_exists
     *
     * @return bool|null
     */
    public function getProfileExists(): ?bool
    {
        return $this->container['profile_exists'];
    }

    /**
     * Sets profile_exists
     *
     * @param bool|null $profile_exists `false` when the property has no host profile on Booking.com yet; the fields below are then empty.
     *
     * @return $this
     */
    public function setProfileExists(?bool $profile_exists): static
    {
        if (is_null($profile_exists)) {
            throw new InvalidArgumentException('non-nullable profile_exists cannot be null');
        }
        $this->container['profile_exists'] = $profile_exists;

        return $this;
    }

    /**
     * Gets name_or_company
     *
     * @return string|null
     */
    public function getNameOrCompany(): ?string
    {
        return $this->container['name_or_company'];
    }

    /**
     * Sets name_or_company
     *
     * @param string|null $name_or_company The host's name, or the company name.
     *
     * @return $this
     */
    public function setNameOrCompany(?string $name_or_company): static
    {
        if (is_null($name_or_company)) {
            array_push($this->openAPINullablesSetToNull, 'name_or_company');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('name_or_company', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['name_or_company'] = $name_or_company;

        return $this;
    }

    /**
     * Gets is_company_profile
     *
     * @return bool|null
     */
    public function getIsCompanyProfile(): ?bool
    {
        return $this->container['is_company_profile'];
    }

    /**
     * Sets is_company_profile
     *
     * @param bool|null $is_company_profile `true`: a company (name + logo); `false`: a person.
     *
     * @return $this
     */
    public function setIsCompanyProfile(?bool $is_company_profile): static
    {
        if (is_null($is_company_profile)) {
            array_push($this->openAPINullablesSetToNull, 'is_company_profile');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('is_company_profile', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['is_company_profile'] = $is_company_profile;

        return $this;
    }

    /**
     * Gets host_location
     *
     * @return string|null
     */
    public function getHostLocation(): ?string
    {
        return $this->container['host_location'];
    }

    /**
     * Sets host_location
     *
     * @param string|null $host_location Whether the host lives at or next to the property.
     *
     * @return $this
     */
    public function setHostLocation(?string $host_location): static
    {
        if (is_null($host_location)) {
            array_push($this->openAPINullablesSetToNull, 'host_location');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('host_location', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['host_location'] = $host_location;

        return $this;
    }

    /**
     * Gets built_date
     *
     * @return \DateTime|null
     */
    public function getBuiltDate(): ?\DateTime
    {
        return $this->container['built_date'];
    }

    /**
     * Sets built_date
     *
     * @param \DateTime|null $built_date built_date
     *
     * @return $this
     */
    public function setBuiltDate(?\DateTime $built_date): static
    {
        if (is_null($built_date)) {
            array_push($this->openAPINullablesSetToNull, 'built_date');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('built_date', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['built_date'] = $built_date;

        return $this;
    }

    /**
     * Gets renovated_date
     *
     * @return \DateTime|null
     */
    public function getRenovatedDate(): ?\DateTime
    {
        return $this->container['renovated_date'];
    }

    /**
     * Sets renovated_date
     *
     * @param \DateTime|null $renovated_date Booking.com `renovating_date`.
     *
     * @return $this
     */
    public function setRenovatedDate(?\DateTime $renovated_date): static
    {
        if (is_null($renovated_date)) {
            array_push($this->openAPINullablesSetToNull, 'renovated_date');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('renovated_date', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['renovated_date'] = $renovated_date;

        return $this;
    }

    /**
     * Gets renting_since
     *
     * @return \DateTime|null
     */
    public function getRentingSince(): ?\DateTime
    {
        return $this->container['renting_since'];
    }

    /**
     * Sets renting_since
     *
     * @param \DateTime|null $renting_since Since when the property has been rented out (Booking.com `renting_date`).
     *
     * @return $this
     */
    public function setRentingSince(?\DateTime $renting_since): static
    {
        if (is_null($renting_since)) {
            array_push($this->openAPINullablesSetToNull, 'renting_since');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('renting_since', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['renting_since'] = $renting_since;

        return $this;
    }

    /**
     * Gets photo_url
     *
     * @return string|null
     */
    public function getPhotoUrl(): ?string
    {
        return $this->container['photo_url'];
    }

    /**
     * Sets photo_url
     *
     * @param string|null $photo_url Booking.com's copy of the host photo or logo.
     *
     * @return $this
     */
    public function setPhotoUrl(?string $photo_url): static
    {
        if (is_null($photo_url)) {
            array_push($this->openAPINullablesSetToNull, 'photo_url');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('photo_url', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['photo_url'] = $photo_url;

        return $this;
    }

    /**
     * Gets languages_spoken
     *
     * @return string[]|null
     */
    public function getLanguagesSpoken(): ?array
    {
        return $this->container['languages_spoken'];
    }

    /**
     * Sets languages_spoken
     *
     * @param string[]|null $languages_spoken Booking.com language codes.
     *
     * @return $this
     */
    public function setLanguagesSpoken(?array $languages_spoken): static
    {
        if (is_null($languages_spoken)) {
            throw new InvalidArgumentException('non-nullable languages_spoken cannot be null');
        }
        $this->container['languages_spoken'] = $languages_spoken;

        return $this;
    }

    /**
     * Gets messages
     *
     * @return \Repull\Model\BookingHostMessages|null
     */
    public function getMessages(): ?\Repull\Model\BookingHostMessages
    {
        return $this->container['messages'];
    }

    /**
     * Sets messages
     *
     * @param \Repull\Model\BookingHostMessages|null $messages messages
     *
     * @return $this
     */
    public function setMessages(?\Repull\Model\BookingHostMessages $messages): static
    {
        if (is_null($messages)) {
            throw new InvalidArgumentException('non-nullable messages cannot be null');
        }
        $this->container['messages'] = $messages;

        return $this;
    }

    /**
     * Gets import_notice
     *
     * @return \Repull\Model\ImportNotice|null
     */
    public function getImportNotice(): ?\Repull\Model\ImportNotice
    {
        return $this->container['import_notice'];
    }

    /**
     * Sets import_notice
     *
     * @param \Repull\Model\ImportNotice|null $import_notice import_notice
     *
     * @return $this
     */
    public function setImportNotice(?\Repull\Model\ImportNotice $import_notice): static
    {
        if (is_null($import_notice)) {
            throw new InvalidArgumentException('non-nullable import_notice cannot be null');
        }
        $this->container['import_notice'] = $import_notice;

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


