<?php
/**
 * ListingContractStatusChangedPayload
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
 * ListingContractStatusChangedPayload Class Doc Comment
 *
 * @description Payload for &#x60;listing.contract.status_changed&#x60;: a rental agreement file on an Airbnb listing passed Airbnb&#39;s check (&#x60;active&#x60;), failed it (&#x60;failed&#x60;), was still being checked at Repull&#39;s last check 48 minutes after the upload (&#x60;check_timed_out&#x60;), or a language was deleted (&#x60;deleted&#x60;). One event per file per outcome, for every workspace that has the listing. Guide: https://repull.dev/docs/channels/airbnb/contracts.
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class ListingContractStatusChangedPayload implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'ListingContractStatusChangedPayload';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'object' => '\Repull\Model\ListingWebhookObject',
        'locale' => 'string',
        'status' => 'string',
        'previous_status' => 'string',
        'upload_id' => 'string',
        'original_file_name' => 'string',
        'serving_uri' => 'string',
        'replaced_active_file' => 'bool',
        'contract_deleted' => 'bool',
        'reason' => 'string',
        'status_changed_at' => '\DateTime'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'object' => null,
        'locale' => null,
        'status' => null,
        'previous_status' => null,
        'upload_id' => null,
        'original_file_name' => null,
        'serving_uri' => null,
        'replaced_active_file' => null,
        'contract_deleted' => null,
        'reason' => null,
        'status_changed_at' => 'date-time'
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'object' => false,
        'locale' => false,
        'status' => false,
        'previous_status' => true,
        'upload_id' => true,
        'original_file_name' => true,
        'serving_uri' => true,
        'replaced_active_file' => false,
        'contract_deleted' => false,
        'reason' => true,
        'status_changed_at' => false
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
        'object' => 'object',
        'locale' => 'locale',
        'status' => 'status',
        'previous_status' => 'previousStatus',
        'upload_id' => 'uploadId',
        'original_file_name' => 'originalFileName',
        'serving_uri' => 'servingUri',
        'replaced_active_file' => 'replacedActiveFile',
        'contract_deleted' => 'contractDeleted',
        'reason' => 'reason',
        'status_changed_at' => 'statusChangedAt'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'object' => 'setObject',
        'locale' => 'setLocale',
        'status' => 'setStatus',
        'previous_status' => 'setPreviousStatus',
        'upload_id' => 'setUploadId',
        'original_file_name' => 'setOriginalFileName',
        'serving_uri' => 'setServingUri',
        'replaced_active_file' => 'setReplacedActiveFile',
        'contract_deleted' => 'setContractDeleted',
        'reason' => 'setReason',
        'status_changed_at' => 'setStatusChangedAt'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'object' => 'getObject',
        'locale' => 'getLocale',
        'status' => 'getStatus',
        'previous_status' => 'getPreviousStatus',
        'upload_id' => 'getUploadId',
        'original_file_name' => 'getOriginalFileName',
        'serving_uri' => 'getServingUri',
        'replaced_active_file' => 'getReplacedActiveFile',
        'contract_deleted' => 'getContractDeleted',
        'reason' => 'getReason',
        'status_changed_at' => 'getStatusChangedAt'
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

    public const STATUS_ACTIVE = 'active';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CHECK_TIMED_OUT = 'check_timed_out';
    public const STATUS_DELETED = 'deleted';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getStatusAllowableValues()
    {
        return [
            self::STATUS_ACTIVE,
            self::STATUS_FAILED,
            self::STATUS_CHECK_TIMED_OUT,
            self::STATUS_DELETED,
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
        $this->setIfExists('object', $data ?? [], null);
        $this->setIfExists('locale', $data ?? [], null);
        $this->setIfExists('status', $data ?? [], null);
        $this->setIfExists('previous_status', $data ?? [], null);
        $this->setIfExists('upload_id', $data ?? [], null);
        $this->setIfExists('original_file_name', $data ?? [], null);
        $this->setIfExists('serving_uri', $data ?? [], null);
        $this->setIfExists('replaced_active_file', $data ?? [], null);
        $this->setIfExists('contract_deleted', $data ?? [], null);
        $this->setIfExists('reason', $data ?? [], null);
        $this->setIfExists('status_changed_at', $data ?? [], null);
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

        if ($this->container['object'] === null) {
            $invalidProperties[] = "'object' can't be null";
        }
        if ($this->container['locale'] === null) {
            $invalidProperties[] = "'locale' can't be null";
        }
        if ($this->container['status'] === null) {
            $invalidProperties[] = "'status' can't be null";
        }
        $allowedValues = self::getStatusAllowableValues();
        if (!is_null($this->container['status']) && !in_array($this->container['status'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'status', must be one of '%s'",
                $this->container['status'],
                implode("', '", $allowedValues)
            );
        }

        if ($this->container['previous_status'] === null && !$this->isNullableSetToNull('previous_status')) {
            $invalidProperties[] = "'previous_status' is required";
        }
        if ($this->container['upload_id'] === null && !$this->isNullableSetToNull('upload_id')) {
            $invalidProperties[] = "'upload_id' is required";
        }
        if ($this->container['original_file_name'] === null && !$this->isNullableSetToNull('original_file_name')) {
            $invalidProperties[] = "'original_file_name' is required";
        }
        if ($this->container['serving_uri'] === null && !$this->isNullableSetToNull('serving_uri')) {
            $invalidProperties[] = "'serving_uri' is required";
        }
        if ($this->container['replaced_active_file'] === null) {
            $invalidProperties[] = "'replaced_active_file' can't be null";
        }
        if ($this->container['contract_deleted'] === null) {
            $invalidProperties[] = "'contract_deleted' can't be null";
        }
        if ($this->container['reason'] === null && !$this->isNullableSetToNull('reason')) {
            $invalidProperties[] = "'reason' is required";
        }
        if ($this->container['status_changed_at'] === null) {
            $invalidProperties[] = "'status_changed_at' can't be null";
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
     * Gets object
     *
     * @return \Repull\Model\ListingWebhookObject
     */
    public function getObject(): \Repull\Model\ListingWebhookObject
    {
        return $this->container['object'];
    }

    /**
     * Sets object
     *
     * @param \Repull\Model\ListingWebhookObject $object object
     *
     * @return $this
     */
    public function setObject(\Repull\Model\ListingWebhookObject $object): static
    {
        if (is_null($object)) {
            throw new InvalidArgumentException('non-nullable object cannot be null');
        }
        $this->container['object'] = $object;

        return $this;
    }

    /**
     * Gets locale
     *
     * @return string
     */
    public function getLocale(): string
    {
        return $this->container['locale'];
    }

    /**
     * Sets locale
     *
     * @param string $locale The language of the file.
     *
     * @return $this
     */
    public function setLocale(string $locale): static
    {
        if (is_null($locale)) {
            throw new InvalidArgumentException('non-nullable locale cannot be null');
        }
        $this->container['locale'] = $locale;

        return $this;
    }

    /**
     * Gets status
     *
     * @return string
     */
    public function getStatus(): string
    {
        return $this->container['status'];
    }

    /**
     * Sets status
     *
     * @param string $status `active`: guests see the file. `failed`: Airbnb did not approve it — upload a corrected file. `check_timed_out`: Airbnb had not finished 48 minutes after the upload; read `GET …/contracts` later. `deleted`: the language was removed.
     *
     * @return $this
     */
    public function setStatus(string $status): static
    {
        if (is_null($status)) {
            throw new InvalidArgumentException('non-nullable status cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['status'] = $status;

        return $this;
    }

    /**
     * Gets previous_status
     *
     * @return string|null
     */
    public function getPreviousStatus(): ?string
    {
        return $this->container['previous_status'];
    }

    /**
     * Sets previous_status
     *
     * @param string|null $previous_status `in_review` for an upload; the file's status before a delete.
     *
     * @return $this
     */
    public function setPreviousStatus(?string $previous_status): static
    {
        if (is_null($previous_status)) {
            array_push($this->openAPINullablesSetToNull, 'previous_status');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('previous_status', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['previous_status'] = $previous_status;

        return $this;
    }

    /**
     * Gets upload_id
     *
     * @return string|null
     */
    public function getUploadId(): ?string
    {
        return $this->container['upload_id'];
    }

    /**
     * Sets upload_id
     *
     * @param string|null $upload_id The `uploadId` the upload answered with; `null` on `deleted`.
     *
     * @return $this
     */
    public function setUploadId(?string $upload_id): static
    {
        if (is_null($upload_id)) {
            array_push($this->openAPINullablesSetToNull, 'upload_id');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('upload_id', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['upload_id'] = $upload_id;

        return $this;
    }

    /**
     * Gets original_file_name
     *
     * @return string|null
     */
    public function getOriginalFileName(): ?string
    {
        return $this->container['original_file_name'];
    }

    /**
     * Sets original_file_name
     *
     * @param string|null $original_file_name original_file_name
     *
     * @return $this
     */
    public function setOriginalFileName(?string $original_file_name): static
    {
        if (is_null($original_file_name)) {
            array_push($this->openAPINullablesSetToNull, 'original_file_name');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('original_file_name', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['original_file_name'] = $original_file_name;

        return $this;
    }

    /**
     * Gets serving_uri
     *
     * @return string|null
     */
    public function getServingUri(): ?string
    {
        return $this->container['serving_uri'];
    }

    /**
     * Sets serving_uri
     *
     * @param string|null $serving_uri Where guests download the file (on `active`).
     *
     * @return $this
     */
    public function setServingUri(?string $serving_uri): static
    {
        if (is_null($serving_uri)) {
            array_push($this->openAPINullablesSetToNull, 'serving_uri');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('serving_uri', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['serving_uri'] = $serving_uri;

        return $this;
    }

    /**
     * Gets replaced_active_file
     *
     * @return bool
     */
    public function getReplacedActiveFile(): bool
    {
        return $this->container['replaced_active_file'];
    }

    /**
     * Sets replaced_active_file
     *
     * @param bool $replaced_active_file On `active`: the new file replaced the language's previous file.
     *
     * @return $this
     */
    public function setReplacedActiveFile(bool $replaced_active_file): static
    {
        if (is_null($replaced_active_file)) {
            throw new InvalidArgumentException('non-nullable replaced_active_file cannot be null');
        }
        $this->container['replaced_active_file'] = $replaced_active_file;

        return $this;
    }

    /**
     * Gets contract_deleted
     *
     * @return bool
     */
    public function getContractDeleted(): bool
    {
        return $this->container['contract_deleted'];
    }

    /**
     * Sets contract_deleted
     *
     * @param bool $contract_deleted On `deleted`: this was the last file, so the listing has no contract any more.
     *
     * @return $this
     */
    public function setContractDeleted(bool $contract_deleted): static
    {
        if (is_null($contract_deleted)) {
            throw new InvalidArgumentException('non-nullable contract_deleted cannot be null');
        }
        $this->container['contract_deleted'] = $contract_deleted;

        return $this;
    }

    /**
     * Gets reason
     *
     * @return string|null
     */
    public function getReason(): ?string
    {
        return $this->container['reason'];
    }

    /**
     * Sets reason
     *
     * @param string|null $reason Why, on `failed` and `check_timed_out`.
     *
     * @return $this
     */
    public function setReason(?string $reason): static
    {
        if (is_null($reason)) {
            array_push($this->openAPINullablesSetToNull, 'reason');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('reason', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['reason'] = $reason;

        return $this;
    }

    /**
     * Gets status_changed_at
     *
     * @return \DateTime
     */
    public function getStatusChangedAt(): \DateTime
    {
        return $this->container['status_changed_at'];
    }

    /**
     * Sets status_changed_at
     *
     * @param \DateTime $status_changed_at status_changed_at
     *
     * @return $this
     */
    public function setStatusChangedAt(\DateTime $status_changed_at): static
    {
        if (is_null($status_changed_at)) {
            throw new InvalidArgumentException('non-nullable status_changed_at cannot be null');
        }
        $this->container['status_changed_at'] = $status_changed_at;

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


