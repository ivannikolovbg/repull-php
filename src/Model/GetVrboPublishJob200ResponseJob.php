<?php
/**
 * GetVrboPublishJob200ResponseJob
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
 * GetVrboPublishJob200ResponseJob Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class GetVrboPublishJob200ResponseJob implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'getVrboPublishJob_200_response_job';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'job_id' => 'string',
        'mode' => 'string',
        'status' => 'string',
        'listing_id' => 'int',
        'account_id' => 'string',
        'steps' => 'string[]',
        'error' => 'string',
        'vrbo_listing_number' => 'string',
        'property_id' => 'string',
        'linked' => 'bool',
        'rejected_photos' => '\Repull\Model\GetVrboPublishJob200ResponseJobRejectedPhotosInner[]',
        'adjustments' => 'string[]',
        'resumed_property_id' => 'string',
        'follow_up' => '\Repull\Model\GetVrboPublishJob200ResponseJobFollowUp',
        'sections' => '\Repull\Model\GetVrboPublishJob200ResponseJobSectionsInner[]',
        'skipped' => '\Repull\Model\GetVrboPublishJob200ResponseJobSkippedInner[]',
        'started_at' => '\DateTime',
        'finished_at' => '\DateTime'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'job_id' => null,
        'mode' => null,
        'status' => null,
        'listing_id' => null,
        'account_id' => null,
        'steps' => null,
        'error' => null,
        'vrbo_listing_number' => null,
        'property_id' => null,
        'linked' => null,
        'rejected_photos' => null,
        'adjustments' => null,
        'resumed_property_id' => null,
        'follow_up' => null,
        'sections' => null,
        'skipped' => null,
        'started_at' => 'date-time',
        'finished_at' => 'date-time'
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'job_id' => false,
        'mode' => false,
        'status' => false,
        'listing_id' => false,
        'account_id' => true,
        'steps' => false,
        'error' => true,
        'vrbo_listing_number' => true,
        'property_id' => true,
        'linked' => false,
        'rejected_photos' => false,
        'adjustments' => false,
        'resumed_property_id' => true,
        'follow_up' => true,
        'sections' => false,
        'skipped' => false,
        'started_at' => false,
        'finished_at' => true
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
        'job_id' => 'jobId',
        'mode' => 'mode',
        'status' => 'status',
        'listing_id' => 'listingId',
        'account_id' => 'accountId',
        'steps' => 'steps',
        'error' => 'error',
        'vrbo_listing_number' => 'vrboListingNumber',
        'property_id' => 'propertyId',
        'linked' => 'linked',
        'rejected_photos' => 'rejectedPhotos',
        'adjustments' => 'adjustments',
        'resumed_property_id' => 'resumedPropertyId',
        'follow_up' => 'followUp',
        'sections' => 'sections',
        'skipped' => 'skipped',
        'started_at' => 'startedAt',
        'finished_at' => 'finishedAt'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'job_id' => 'setJobId',
        'mode' => 'setMode',
        'status' => 'setStatus',
        'listing_id' => 'setListingId',
        'account_id' => 'setAccountId',
        'steps' => 'setSteps',
        'error' => 'setError',
        'vrbo_listing_number' => 'setVrboListingNumber',
        'property_id' => 'setPropertyId',
        'linked' => 'setLinked',
        'rejected_photos' => 'setRejectedPhotos',
        'adjustments' => 'setAdjustments',
        'resumed_property_id' => 'setResumedPropertyId',
        'follow_up' => 'setFollowUp',
        'sections' => 'setSections',
        'skipped' => 'setSkipped',
        'started_at' => 'setStartedAt',
        'finished_at' => 'setFinishedAt'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'job_id' => 'getJobId',
        'mode' => 'getMode',
        'status' => 'getStatus',
        'listing_id' => 'getListingId',
        'account_id' => 'getAccountId',
        'steps' => 'getSteps',
        'error' => 'getError',
        'vrbo_listing_number' => 'getVrboListingNumber',
        'property_id' => 'getPropertyId',
        'linked' => 'getLinked',
        'rejected_photos' => 'getRejectedPhotos',
        'adjustments' => 'getAdjustments',
        'resumed_property_id' => 'getResumedPropertyId',
        'follow_up' => 'getFollowUp',
        'sections' => 'getSections',
        'skipped' => 'getSkipped',
        'started_at' => 'getStartedAt',
        'finished_at' => 'getFinishedAt'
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

    public const MODE_CREATE = 'create';
    public const MODE_UPDATE = 'update';
    public const STATUS_RUNNING = 'running';
    public const STATUS_DONE = 'done';
    public const STATUS_FAILED = 'failed';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getModeAllowableValues()
    {
        return [
            self::MODE_CREATE,
            self::MODE_UPDATE,
        ];
    }

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getStatusAllowableValues()
    {
        return [
            self::STATUS_RUNNING,
            self::STATUS_DONE,
            self::STATUS_FAILED,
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
        $this->setIfExists('job_id', $data ?? [], null);
        $this->setIfExists('mode', $data ?? [], null);
        $this->setIfExists('status', $data ?? [], null);
        $this->setIfExists('listing_id', $data ?? [], null);
        $this->setIfExists('account_id', $data ?? [], null);
        $this->setIfExists('steps', $data ?? [], null);
        $this->setIfExists('error', $data ?? [], null);
        $this->setIfExists('vrbo_listing_number', $data ?? [], null);
        $this->setIfExists('property_id', $data ?? [], null);
        $this->setIfExists('linked', $data ?? [], null);
        $this->setIfExists('rejected_photos', $data ?? [], null);
        $this->setIfExists('adjustments', $data ?? [], null);
        $this->setIfExists('resumed_property_id', $data ?? [], null);
        $this->setIfExists('follow_up', $data ?? [], null);
        $this->setIfExists('sections', $data ?? [], null);
        $this->setIfExists('skipped', $data ?? [], null);
        $this->setIfExists('started_at', $data ?? [], null);
        $this->setIfExists('finished_at', $data ?? [], null);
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

        $allowedValues = self::getModeAllowableValues();
        if (!is_null($this->container['mode']) && !in_array($this->container['mode'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'mode', must be one of '%s'",
                $this->container['mode'],
                implode("', '", $allowedValues)
            );
        }

        $allowedValues = self::getStatusAllowableValues();
        if (!is_null($this->container['status']) && !in_array($this->container['status'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'status', must be one of '%s'",
                $this->container['status'],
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
     * Gets job_id
     *
     * @return string|null
     */
    public function getJobId(): ?string
    {
        return $this->container['job_id'];
    }

    /**
     * Sets job_id
     *
     * @param string|null $job_id Pass to `GET /v1/listings/{id}/publish/vrbo?jobId=`. A creation is `vrbo_<n>_<n>`, a push onto an existing Vrbo listing `vrbo_push_<n>_<n>`.
     *
     * @return $this
     */
    public function setJobId(?string $job_id): static
    {
        if (is_null($job_id)) {
            throw new InvalidArgumentException('non-nullable job_id cannot be null');
        }
        $this->container['job_id'] = $job_id;

        return $this;
    }

    /**
     * Gets mode
     *
     * @return string|null
     */
    public function getMode(): ?string
    {
        return $this->container['mode'];
    }

    /**
     * Sets mode
     *
     * @param string|null $mode `create`: the listing is being created on Vrbo. `update`: it was already on Vrbo and its content is being pushed onto that listing.
     *
     * @return $this
     */
    public function setMode(?string $mode): static
    {
        if (is_null($mode)) {
            throw new InvalidArgumentException('non-nullable mode cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['mode'] = $mode;

        return $this;
    }

    /**
     * Gets status
     *
     * @return string|null
     */
    public function getStatus(): ?string
    {
        return $this->container['status'];
    }

    /**
     * Sets status
     *
     * @param string|null $status status
     *
     * @return $this
     */
    public function setStatus(?string $status): static
    {
        if (is_null($status)) {
            throw new InvalidArgumentException('non-nullable status cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['status'] = $status;

        return $this;
    }

    /**
     * Gets listing_id
     *
     * @return int|null
     */
    public function getListingId(): ?int
    {
        return $this->container['listing_id'];
    }

    /**
     * Sets listing_id
     *
     * @param int|null $listing_id listing_id
     *
     * @return $this
     */
    public function setListingId(?int $listing_id): static
    {
        if (is_null($listing_id)) {
            throw new InvalidArgumentException('non-nullable listing_id cannot be null');
        }
        $this->container['listing_id'] = $listing_id;

        return $this;
    }

    /**
     * Gets account_id
     *
     * @return string|null
     */
    public function getAccountId(): ?string
    {
        return $this->container['account_id'];
    }

    /**
     * Sets account_id
     *
     * @param string|null $account_id The Vrbo account the listing is created in, as its handle `vrbo:{Vrbo account id}`. `null` until Vrbo's account id is captured for the sign-in.
     *
     * @return $this
     */
    public function setAccountId(?string $account_id): static
    {
        if (is_null($account_id)) {
            array_push($this->openAPINullablesSetToNull, 'account_id');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('account_id', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['account_id'] = $account_id;

        return $this;
    }

    /**
     * Gets steps
     *
     * @return string[]|null
     */
    public function getSteps(): ?array
    {
        return $this->container['steps'];
    }

    /**
     * Sets steps
     *
     * @param string[]|null $steps Steps Vrbo has finished, in order: create, amenities, property type, rooms, photos, headline + description, house rules, rate, booking options, publish, fees, cancellation policy, …
     *
     * @return $this
     */
    public function setSteps(?array $steps): static
    {
        if (is_null($steps)) {
            throw new InvalidArgumentException('non-nullable steps cannot be null');
        }
        $this->container['steps'] = $steps;

        return $this;
    }

    /**
     * Gets error
     *
     * @return string|null
     */
    public function getError(): ?string
    {
        return $this->container['error'];
    }

    /**
     * Sets error
     *
     * @param string|null $error Vrbo's reason when `status` is `failed`.
     *
     * @return $this
     */
    public function setError(?string $error): static
    {
        if (is_null($error)) {
            array_push($this->openAPINullablesSetToNull, 'error');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('error', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['error'] = $error;

        return $this;
    }

    /**
     * Gets vrbo_listing_number
     *
     * @return string|null
     */
    public function getVrboListingNumber(): ?string
    {
        return $this->container['vrbo_listing_number'];
    }

    /**
     * Sets vrbo_listing_number
     *
     * @param string|null $vrbo_listing_number The new Vrbo listing number, once Vrbo has published it.
     *
     * @return $this
     */
    public function setVrboListingNumber(?string $vrbo_listing_number): static
    {
        if (is_null($vrbo_listing_number)) {
            array_push($this->openAPINullablesSetToNull, 'vrbo_listing_number');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('vrbo_listing_number', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['vrbo_listing_number'] = $vrbo_listing_number;

        return $this;
    }

    /**
     * Gets property_id
     *
     * @return string|null
     */
    public function getPropertyId(): ?string
    {
        return $this->container['property_id'];
    }

    /**
     * Sets property_id
     *
     * @param string|null $property_id The Vrbo property being built. Send it back as `propertyId` to finish a run that failed part-way.
     *
     * @return $this
     */
    public function setPropertyId(?string $property_id): static
    {
        if (is_null($property_id)) {
            array_push($this->openAPINullablesSetToNull, 'property_id');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('property_id', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['property_id'] = $property_id;

        return $this;
    }

    /**
     * Gets linked
     *
     * @return bool|null
     */
    public function getLinked(): ?bool
    {
        return $this->container['linked'];
    }

    /**
     * Sets linked
     *
     * @param bool|null $linked The new Vrbo unit is linked to the listing with calendar sync on, and the whole calendar has been queued to Vrbo.
     *
     * @return $this
     */
    public function setLinked(?bool $linked): static
    {
        if (is_null($linked)) {
            throw new InvalidArgumentException('non-nullable linked cannot be null');
        }
        $this->container['linked'] = $linked;

        return $this;
    }

    /**
     * Gets rejected_photos
     *
     * @return \Repull\Model\GetVrboPublishJob200ResponseJobRejectedPhotosInner[]|null
     */
    public function getRejectedPhotos(): ?array
    {
        return $this->container['rejected_photos'];
    }

    /**
     * Sets rejected_photos
     *
     * @param \Repull\Model\GetVrboPublishJob200ResponseJobRejectedPhotosInner[]|null $rejected_photos Photos Vrbo's review refused (position in the listing's order, and Vrbo's reason).
     *
     * @return $this
     */
    public function setRejectedPhotos(?array $rejected_photos): static
    {
        if (is_null($rejected_photos)) {
            throw new InvalidArgumentException('non-nullable rejected_photos cannot be null');
        }
        $this->container['rejected_photos'] = $rejected_photos;

        return $this;
    }

    /**
     * Gets adjustments
     *
     * @return string[]|null
     */
    public function getAdjustments(): ?array
    {
        return $this->container['adjustments'];
    }

    /**
     * Sets adjustments
     *
     * @param string[]|null $adjustments POST only: where the Vrbo listing departs from the listing's content because of a Vrbo rule.
     *
     * @return $this
     */
    public function setAdjustments(?array $adjustments): static
    {
        if (is_null($adjustments)) {
            throw new InvalidArgumentException('non-nullable adjustments cannot be null');
        }
        $this->container['adjustments'] = $adjustments;

        return $this;
    }

    /**
     * Gets resumed_property_id
     *
     * @return string|null
     */
    public function getResumedPropertyId(): ?string
    {
        return $this->container['resumed_property_id'];
    }

    /**
     * Sets resumed_property_id
     *
     * @param string|null $resumed_property_id POST only: set when an unfinished Vrbo property of this listing is completed instead of starting a new one.
     *
     * @return $this
     */
    public function setResumedPropertyId(?string $resumed_property_id): static
    {
        if (is_null($resumed_property_id)) {
            array_push($this->openAPINullablesSetToNull, 'resumed_property_id');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('resumed_property_id', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['resumed_property_id'] = $resumed_property_id;

        return $this;
    }

    /**
     * Gets follow_up
     *
     * @return \Repull\Model\GetVrboPublishJob200ResponseJobFollowUp|null
     */
    public function getFollowUp(): ?\Repull\Model\GetVrboPublishJob200ResponseJobFollowUp
    {
        return $this->container['follow_up'];
    }

    /**
     * Sets follow_up
     *
     * @param \Repull\Model\GetVrboPublishJob200ResponseJobFollowUp|null $follow_up follow_up
     *
     * @return $this
     */
    public function setFollowUp(?\Repull\Model\GetVrboPublishJob200ResponseJobFollowUp $follow_up): static
    {
        if (is_null($follow_up)) {
            array_push($this->openAPINullablesSetToNull, 'follow_up');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('follow_up', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['follow_up'] = $follow_up;

        return $this;
    }

    /**
     * Gets sections
     *
     * @return \Repull\Model\GetVrboPublishJob200ResponseJobSectionsInner[]|null
     */
    public function getSections(): ?array
    {
        return $this->container['sections'];
    }

    /**
     * Sets sections
     *
     * @param \Repull\Model\GetVrboPublishJob200ResponseJobSectionsInner[]|null $sections Update only: each section pushed, in order, with what was sent, Vrbo's refusals and what Vrbo has stored after the write.
     *
     * @return $this
     */
    public function setSections(?array $sections): static
    {
        if (is_null($sections)) {
            throw new InvalidArgumentException('non-nullable sections cannot be null');
        }
        $this->container['sections'] = $sections;

        return $this;
    }

    /**
     * Gets skipped
     *
     * @return \Repull\Model\GetVrboPublishJob200ResponseJobSkippedInner[]|null
     */
    public function getSkipped(): ?array
    {
        return $this->container['skipped'];
    }

    /**
     * Sets skipped
     *
     * @param \Repull\Model\GetVrboPublishJob200ResponseJobSkippedInner[]|null $skipped Update only: sections the push leaves as they are on Vrbo, and why (rooms, permits, or no value in the listing content).
     *
     * @return $this
     */
    public function setSkipped(?array $skipped): static
    {
        if (is_null($skipped)) {
            throw new InvalidArgumentException('non-nullable skipped cannot be null');
        }
        $this->container['skipped'] = $skipped;

        return $this;
    }

    /**
     * Gets started_at
     *
     * @return \DateTime|null
     */
    public function getStartedAt(): ?\DateTime
    {
        return $this->container['started_at'];
    }

    /**
     * Sets started_at
     *
     * @param \DateTime|null $started_at Update only.
     *
     * @return $this
     */
    public function setStartedAt(?\DateTime $started_at): static
    {
        if (is_null($started_at)) {
            throw new InvalidArgumentException('non-nullable started_at cannot be null');
        }
        $this->container['started_at'] = $started_at;

        return $this;
    }

    /**
     * Gets finished_at
     *
     * @return \DateTime|null
     */
    public function getFinishedAt(): ?\DateTime
    {
        return $this->container['finished_at'];
    }

    /**
     * Sets finished_at
     *
     * @param \DateTime|null $finished_at Update only.
     *
     * @return $this
     */
    public function setFinishedAt(?\DateTime $finished_at): static
    {
        if (is_null($finished_at)) {
            array_push($this->openAPINullablesSetToNull, 'finished_at');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('finished_at', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['finished_at'] = $finished_at;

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


