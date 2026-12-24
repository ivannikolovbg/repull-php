<?php
/**
 * UpdateVrboListingCheckinGuide200ResponseData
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
 * UpdateVrboListingCheckinGuide200ResponseData Class Doc Comment
 *
 * @description What Vrbo has after the write, read back from Vrbo.
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class UpdateVrboListingCheckinGuide200ResponseData implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'updateVrboListingCheckinGuide_200_response_data';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'check_in' => '\Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideCheckIn',
        'check_out' => '\Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideCheckIn',
        'driving_directions' => '\Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideCheckIn',
        'parking_directions' => '\Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideCheckIn',
        'access' => '\Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideAccess',
        'wifi' => '\Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideWifi',
        'amenities' => 'array<string,\Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideCheckIn>',
        'contacts' => '\Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideContactsInner[]'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'check_in' => null,
        'check_out' => null,
        'driving_directions' => null,
        'parking_directions' => null,
        'access' => null,
        'wifi' => null,
        'amenities' => null,
        'contacts' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'check_in' => true,
        'check_out' => true,
        'driving_directions' => true,
        'parking_directions' => true,
        'access' => true,
        'wifi' => true,
        'amenities' => false,
        'contacts' => false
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
        'driving_directions' => 'drivingDirections',
        'parking_directions' => 'parkingDirections',
        'access' => 'access',
        'wifi' => 'wifi',
        'amenities' => 'amenities',
        'contacts' => 'contacts'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'check_in' => 'setCheckIn',
        'check_out' => 'setCheckOut',
        'driving_directions' => 'setDrivingDirections',
        'parking_directions' => 'setParkingDirections',
        'access' => 'setAccess',
        'wifi' => 'setWifi',
        'amenities' => 'setAmenities',
        'contacts' => 'setContacts'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'check_in' => 'getCheckIn',
        'check_out' => 'getCheckOut',
        'driving_directions' => 'getDrivingDirections',
        'parking_directions' => 'getParkingDirections',
        'access' => 'getAccess',
        'wifi' => 'getWifi',
        'amenities' => 'getAmenities',
        'contacts' => 'getContacts'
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
        $this->setIfExists('driving_directions', $data ?? [], null);
        $this->setIfExists('parking_directions', $data ?? [], null);
        $this->setIfExists('access', $data ?? [], null);
        $this->setIfExists('wifi', $data ?? [], null);
        $this->setIfExists('amenities', $data ?? [], null);
        $this->setIfExists('contacts', $data ?? [], null);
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
     * @return \Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideCheckIn|null
     */
    public function getCheckIn(): ?\Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideCheckIn
    {
        return $this->container['check_in'];
    }

    /**
     * Sets check_in
     *
     * @param \Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideCheckIn|null $check_in check_in
     *
     * @return $this
     */
    public function setCheckIn(?\Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideCheckIn $check_in): static
    {
        if (is_null($check_in)) {
            array_push($this->openAPINullablesSetToNull, 'check_in');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('check_in', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['check_in'] = $check_in;

        return $this;
    }

    /**
     * Gets check_out
     *
     * @return \Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideCheckIn|null
     */
    public function getCheckOut(): ?\Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideCheckIn
    {
        return $this->container['check_out'];
    }

    /**
     * Sets check_out
     *
     * @param \Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideCheckIn|null $check_out check_out
     *
     * @return $this
     */
    public function setCheckOut(?\Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideCheckIn $check_out): static
    {
        if (is_null($check_out)) {
            array_push($this->openAPINullablesSetToNull, 'check_out');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('check_out', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['check_out'] = $check_out;

        return $this;
    }

    /**
     * Gets driving_directions
     *
     * @return \Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideCheckIn|null
     */
    public function getDrivingDirections(): ?\Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideCheckIn
    {
        return $this->container['driving_directions'];
    }

    /**
     * Sets driving_directions
     *
     * @param \Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideCheckIn|null $driving_directions driving_directions
     *
     * @return $this
     */
    public function setDrivingDirections(?\Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideCheckIn $driving_directions): static
    {
        if (is_null($driving_directions)) {
            array_push($this->openAPINullablesSetToNull, 'driving_directions');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('driving_directions', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['driving_directions'] = $driving_directions;

        return $this;
    }

    /**
     * Gets parking_directions
     *
     * @return \Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideCheckIn|null
     */
    public function getParkingDirections(): ?\Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideCheckIn
    {
        return $this->container['parking_directions'];
    }

    /**
     * Sets parking_directions
     *
     * @param \Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideCheckIn|null $parking_directions parking_directions
     *
     * @return $this
     */
    public function setParkingDirections(?\Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideCheckIn $parking_directions): static
    {
        if (is_null($parking_directions)) {
            array_push($this->openAPINullablesSetToNull, 'parking_directions');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('parking_directions', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['parking_directions'] = $parking_directions;

        return $this;
    }

    /**
     * Gets access
     *
     * @return \Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideAccess|null
     */
    public function getAccess(): ?\Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideAccess
    {
        return $this->container['access'];
    }

    /**
     * Sets access
     *
     * @param \Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideAccess|null $access access
     *
     * @return $this
     */
    public function setAccess(?\Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideAccess $access): static
    {
        if (is_null($access)) {
            array_push($this->openAPINullablesSetToNull, 'access');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('access', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['access'] = $access;

        return $this;
    }

    /**
     * Gets wifi
     *
     * @return \Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideWifi|null
     */
    public function getWifi(): ?\Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideWifi
    {
        return $this->container['wifi'];
    }

    /**
     * Sets wifi
     *
     * @param \Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideWifi|null $wifi wifi
     *
     * @return $this
     */
    public function setWifi(?\Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideWifi $wifi): static
    {
        if (is_null($wifi)) {
            array_push($this->openAPINullablesSetToNull, 'wifi');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('wifi', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['wifi'] = $wifi;

        return $this;
    }

    /**
     * Gets amenities
     *
     * @return array<string,\Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideCheckIn>|null
     */
    public function getAmenities(): ?array
    {
        return $this->container['amenities'];
    }

    /**
     * Sets amenities
     *
     * @param array<string,\Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideCheckIn>|null $amenities Keyed by Vrbo amenity id (e.g. HOT_TUB_HOSPITALITY).
     *
     * @return $this
     */
    public function setAmenities(?array $amenities): static
    {
        if (is_null($amenities)) {
            throw new InvalidArgumentException('non-nullable amenities cannot be null');
        }
        $this->container['amenities'] = $amenities;

        return $this;
    }

    /**
     * Gets contacts
     *
     * @return \Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideContactsInner[]|null
     */
    public function getContacts(): ?array
    {
        return $this->container['contacts'];
    }

    /**
     * Sets contacts
     *
     * @param \Repull\Model\GetVrboListingContent200ResponseSectionsCheckinGuideContactsInner[]|null $contacts contacts
     *
     * @return $this
     */
    public function setContacts(?array $contacts): static
    {
        if (is_null($contacts)) {
            throw new InvalidArgumentException('non-nullable contacts cannot be null');
        }
        $this->container['contacts'] = $contacts;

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


