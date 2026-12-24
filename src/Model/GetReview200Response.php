<?php
/**
 * GetReview200Response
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
 * GetReview200Response Class Doc Comment
 *
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class GetReview200Response implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'getReview_200_response';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'account' => '\Repull\Model\RecordAccount',
        'id' => 'string',
        'external_id' => 'string',
        'platform' => 'string',
        'pms' => 'string',
        'listing_id' => 'string',
        'provider_property_id' => 'string',
        'reservation_id' => 'string',
        'reservation_confirmation_code' => 'string',
        'guest_id' => 'string',
        'guest_name' => 'string',
        'reviewer_role' => 'string',
        'rating' => 'float',
        'categories' => '\Repull\Model\ReviewCategory[]',
        'public_review' => 'string',
        'private_feedback' => 'string',
        'is_reviewee_recommended' => 'bool',
        'response' => '\Repull\Model\ReviewResponse',
        'reply_status' => 'string',
        'reply_status_at' => '\DateTime',
        'submitted_at' => '\DateTime',
        'updated_at' => '\DateTime',
        'expires_at' => '\DateTime',
        'hidden' => 'bool',
        'language' => 'string',
        'import_notice' => '\Repull\Model\ImportNotice'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'account' => null,
        'id' => null,
        'external_id' => null,
        'platform' => null,
        'pms' => null,
        'listing_id' => null,
        'provider_property_id' => null,
        'reservation_id' => null,
        'reservation_confirmation_code' => null,
        'guest_id' => null,
        'guest_name' => null,
        'reviewer_role' => null,
        'rating' => null,
        'categories' => null,
        'public_review' => null,
        'private_feedback' => null,
        'is_reviewee_recommended' => null,
        'response' => null,
        'reply_status' => null,
        'reply_status_at' => 'date-time',
        'submitted_at' => 'date-time',
        'updated_at' => 'date-time',
        'expires_at' => 'date-time',
        'hidden' => null,
        'language' => null,
        'import_notice' => null
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'account' => true,
        'id' => false,
        'external_id' => false,
        'platform' => true,
        'pms' => true,
        'listing_id' => true,
        'provider_property_id' => true,
        'reservation_id' => true,
        'reservation_confirmation_code' => true,
        'guest_id' => true,
        'guest_name' => true,
        'reviewer_role' => false,
        'rating' => true,
        'categories' => false,
        'public_review' => true,
        'private_feedback' => true,
        'is_reviewee_recommended' => true,
        'response' => true,
        'reply_status' => true,
        'reply_status_at' => true,
        'submitted_at' => true,
        'updated_at' => true,
        'expires_at' => true,
        'hidden' => false,
        'language' => true,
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
        'account' => 'account',
        'id' => 'id',
        'external_id' => 'externalId',
        'platform' => 'platform',
        'pms' => 'pms',
        'listing_id' => 'listingId',
        'provider_property_id' => 'providerPropertyId',
        'reservation_id' => 'reservationId',
        'reservation_confirmation_code' => 'reservationConfirmationCode',
        'guest_id' => 'guestId',
        'guest_name' => 'guestName',
        'reviewer_role' => 'reviewerRole',
        'rating' => 'rating',
        'categories' => 'categories',
        'public_review' => 'publicReview',
        'private_feedback' => 'privateFeedback',
        'is_reviewee_recommended' => 'isRevieweeRecommended',
        'response' => 'response',
        'reply_status' => 'replyStatus',
        'reply_status_at' => 'replyStatusAt',
        'submitted_at' => 'submittedAt',
        'updated_at' => 'updatedAt',
        'expires_at' => 'expiresAt',
        'hidden' => 'hidden',
        'language' => 'language',
        'import_notice' => 'importNotice'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'account' => 'setAccount',
        'id' => 'setId',
        'external_id' => 'setExternalId',
        'platform' => 'setPlatform',
        'pms' => 'setPms',
        'listing_id' => 'setListingId',
        'provider_property_id' => 'setProviderPropertyId',
        'reservation_id' => 'setReservationId',
        'reservation_confirmation_code' => 'setReservationConfirmationCode',
        'guest_id' => 'setGuestId',
        'guest_name' => 'setGuestName',
        'reviewer_role' => 'setReviewerRole',
        'rating' => 'setRating',
        'categories' => 'setCategories',
        'public_review' => 'setPublicReview',
        'private_feedback' => 'setPrivateFeedback',
        'is_reviewee_recommended' => 'setIsRevieweeRecommended',
        'response' => 'setResponse',
        'reply_status' => 'setReplyStatus',
        'reply_status_at' => 'setReplyStatusAt',
        'submitted_at' => 'setSubmittedAt',
        'updated_at' => 'setUpdatedAt',
        'expires_at' => 'setExpiresAt',
        'hidden' => 'setHidden',
        'language' => 'setLanguage',
        'import_notice' => 'setImportNotice'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'account' => 'getAccount',
        'id' => 'getId',
        'external_id' => 'getExternalId',
        'platform' => 'getPlatform',
        'pms' => 'getPms',
        'listing_id' => 'getListingId',
        'provider_property_id' => 'getProviderPropertyId',
        'reservation_id' => 'getReservationId',
        'reservation_confirmation_code' => 'getReservationConfirmationCode',
        'guest_id' => 'getGuestId',
        'guest_name' => 'getGuestName',
        'reviewer_role' => 'getReviewerRole',
        'rating' => 'getRating',
        'categories' => 'getCategories',
        'public_review' => 'getPublicReview',
        'private_feedback' => 'getPrivateFeedback',
        'is_reviewee_recommended' => 'getIsRevieweeRecommended',
        'response' => 'getResponse',
        'reply_status' => 'getReplyStatus',
        'reply_status_at' => 'getReplyStatusAt',
        'submitted_at' => 'getSubmittedAt',
        'updated_at' => 'getUpdatedAt',
        'expires_at' => 'getExpiresAt',
        'hidden' => 'getHidden',
        'language' => 'getLanguage',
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

    public const PLATFORM_AIRBNB = 'airbnb';
    public const PLATFORM_BOOKING = 'booking';
    public const PLATFORM_VRBO = 'vrbo';
    public const PLATFORM_EXPEDIA = 'expedia';
    public const REVIEWER_ROLE_GUEST = 'guest';
    public const REVIEWER_ROLE_HOST = 'host';
    public const REPLY_STATUS_PUBLISHED = 'published';
    public const REPLY_STATUS_PENDING = 'pending';
    public const REPLY_STATUS_REJECTED = 'rejected';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getPlatformAllowableValues()
    {
        return [
            self::PLATFORM_AIRBNB,
            self::PLATFORM_BOOKING,
            self::PLATFORM_VRBO,
            self::PLATFORM_EXPEDIA,
        ];
    }

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getReviewerRoleAllowableValues()
    {
        return [
            self::REVIEWER_ROLE_GUEST,
            self::REVIEWER_ROLE_HOST,
        ];
    }

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getReplyStatusAllowableValues()
    {
        return [
            self::REPLY_STATUS_PUBLISHED,
            self::REPLY_STATUS_PENDING,
            self::REPLY_STATUS_REJECTED,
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
        $this->setIfExists('account', $data ?? [], null);
        $this->setIfExists('id', $data ?? [], null);
        $this->setIfExists('external_id', $data ?? [], null);
        $this->setIfExists('platform', $data ?? [], null);
        $this->setIfExists('pms', $data ?? [], null);
        $this->setIfExists('listing_id', $data ?? [], null);
        $this->setIfExists('provider_property_id', $data ?? [], null);
        $this->setIfExists('reservation_id', $data ?? [], null);
        $this->setIfExists('reservation_confirmation_code', $data ?? [], null);
        $this->setIfExists('guest_id', $data ?? [], null);
        $this->setIfExists('guest_name', $data ?? [], null);
        $this->setIfExists('reviewer_role', $data ?? [], null);
        $this->setIfExists('rating', $data ?? [], null);
        $this->setIfExists('categories', $data ?? [], null);
        $this->setIfExists('public_review', $data ?? [], null);
        $this->setIfExists('private_feedback', $data ?? [], null);
        $this->setIfExists('is_reviewee_recommended', $data ?? [], null);
        $this->setIfExists('response', $data ?? [], null);
        $this->setIfExists('reply_status', $data ?? [], null);
        $this->setIfExists('reply_status_at', $data ?? [], null);
        $this->setIfExists('submitted_at', $data ?? [], null);
        $this->setIfExists('updated_at', $data ?? [], null);
        $this->setIfExists('expires_at', $data ?? [], null);
        $this->setIfExists('hidden', $data ?? [], null);
        $this->setIfExists('language', $data ?? [], null);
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

        $allowedValues = self::getPlatformAllowableValues();
        if (!is_null($this->container['platform']) && !in_array($this->container['platform'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'platform', must be one of '%s'",
                $this->container['platform'],
                implode("', '", $allowedValues)
            );
        }

        $allowedValues = self::getReviewerRoleAllowableValues();
        if (!is_null($this->container['reviewer_role']) && !in_array($this->container['reviewer_role'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'reviewer_role', must be one of '%s'",
                $this->container['reviewer_role'],
                implode("', '", $allowedValues)
            );
        }

        $allowedValues = self::getReplyStatusAllowableValues();
        if (!is_null($this->container['reply_status']) && !in_array($this->container['reply_status'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'reply_status', must be one of '%s'",
                $this->container['reply_status'],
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
     * Gets account
     *
     * @return \Repull\Model\RecordAccount|null
     */
    public function getAccount(): ?\Repull\Model\RecordAccount
    {
        return $this->container['account'];
    }

    /**
     * Sets account
     *
     * @param \Repull\Model\RecordAccount|null $account The connected account this review belongs to. List endpoint.
     *
     * @return $this
     */
    public function setAccount(?\Repull\Model\RecordAccount $account): static
    {
        if (is_null($account)) {
            array_push($this->openAPINullablesSetToNull, 'account');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('account', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['account'] = $account;

        return $this;
    }

    /**
     * Gets id
     *
     * @return string|null
     */
    public function getId(): ?string
    {
        return $this->container['id'];
    }

    /**
     * Sets id
     *
     * @param string|null $id Internal Repull review id — pass back to `/v1/reviews/{id}`.
     *
     * @return $this
     */
    public function setId(?string $id): static
    {
        if (is_null($id)) {
            throw new InvalidArgumentException('non-nullable id cannot be null');
        }
        $this->container['id'] = $id;

        return $this;
    }

    /**
     * Gets external_id
     *
     * @return string|null
     */
    public function getExternalId(): ?string
    {
        return $this->container['external_id'];
    }

    /**
     * Sets external_id
     *
     * @param string|null $external_id ID in the source channel (Airbnb review id, Booking review id, etc.). Pass as `review_id` to the provider reply endpoint.
     *
     * @return $this
     */
    public function setExternalId(?string $external_id): static
    {
        if (is_null($external_id)) {
            throw new InvalidArgumentException('non-nullable external_id cannot be null');
        }
        $this->container['external_id'] = $external_id;

        return $this;
    }

    /**
     * Gets platform
     *
     * @return string|null
     */
    public function getPlatform(): ?string
    {
        return $this->container['platform'];
    }

    /**
     * Sets platform
     *
     * @param string|null $platform platform
     *
     * @return $this
     */
    public function setPlatform(?string $platform): static
    {
        if (is_null($platform)) {
            array_push($this->openAPINullablesSetToNull, 'platform');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('platform', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['platform'] = $platform;

        return $this;
    }

    /**
     * Gets pms
     *
     * @return string|null
     */
    public function getPms(): ?string
    {
        return $this->container['pms'];
    }

    /**
     * Sets pms
     *
     * @param string|null $pms The PMS this review was read from (`guesty`, `hostaway`, `hospitable`, …) when it came through one — `platform` is still the channel the guest wrote it on, and `reservationId` / `reservationConfirmationCode` point at the stay. A review that also arrives from a directly connected channel is returned once, as the channel's copy (`pms: null`). A reply (`POST /v1/reviews/{id}/reply`) goes through this PMS; `GET /v1/connect/{provider}` → `capabilities.pms.reviews.reply` says whether it can. `null` for a review from a directly connected channel.
     *
     * @return $this
     */
    public function setPms(?string $pms): static
    {
        if (is_null($pms)) {
            array_push($this->openAPINullablesSetToNull, 'pms');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('pms', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['pms'] = $pms;

        return $this;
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
     * @param string|null $listing_id Internal Repull listing id the review is attached to.
     *
     * @return $this
     */
    public function setListingId(?string $listing_id): static
    {
        if (is_null($listing_id)) {
            array_push($this->openAPINullablesSetToNull, 'listing_id');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('listing_id', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['listing_id'] = $listing_id;

        return $this;
    }

    /**
     * Gets provider_property_id
     *
     * @return string|null
     */
    public function getProviderPropertyId(): ?string
    {
        return $this->container['provider_property_id'];
    }

    /**
     * Sets provider_property_id
     *
     * @param string|null $provider_property_id The source channel's own listing/property id for this review (Booking.com hotel/property id, Airbnb listing id, …). To post a host reply on any channel and connection type, use `POST /v1/reviews/{id}/reply`; this id is what the raw `POST /v1/channels/booking/reviews` takes as `property_id` (official Booking.com connection only). `null` when the source listing id has not been mirrored yet.
     *
     * @return $this
     */
    public function setProviderPropertyId(?string $provider_property_id): static
    {
        if (is_null($provider_property_id)) {
            array_push($this->openAPINullablesSetToNull, 'provider_property_id');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('provider_property_id', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['provider_property_id'] = $provider_property_id;

        return $this;
    }

    /**
     * Gets reservation_id
     *
     * @return string|null
     */
    public function getReservationId(): ?string
    {
        return $this->container['reservation_id'];
    }

    /**
     * Sets reservation_id
     *
     * @param string|null $reservation_id reservation_id
     *
     * @return $this
     */
    public function setReservationId(?string $reservation_id): static
    {
        if (is_null($reservation_id)) {
            array_push($this->openAPINullablesSetToNull, 'reservation_id');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('reservation_id', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['reservation_id'] = $reservation_id;

        return $this;
    }

    /**
     * Gets reservation_confirmation_code
     *
     * @return string|null
     */
    public function getReservationConfirmationCode(): ?string
    {
        return $this->container['reservation_confirmation_code'];
    }

    /**
     * Sets reservation_confirmation_code
     *
     * @param string|null $reservation_confirmation_code Channel-side confirmation code for the reservation being reviewed.
     *
     * @return $this
     */
    public function setReservationConfirmationCode(?string $reservation_confirmation_code): static
    {
        if (is_null($reservation_confirmation_code)) {
            array_push($this->openAPINullablesSetToNull, 'reservation_confirmation_code');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('reservation_confirmation_code', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['reservation_confirmation_code'] = $reservation_confirmation_code;

        return $this;
    }

    /**
     * Gets guest_id
     *
     * @return string|null
     */
    public function getGuestId(): ?string
    {
        return $this->container['guest_id'];
    }

    /**
     * Sets guest_id
     *
     * @param string|null $guest_id guest_id
     *
     * @return $this
     */
    public function setGuestId(?string $guest_id): static
    {
        if (is_null($guest_id)) {
            array_push($this->openAPINullablesSetToNull, 'guest_id');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('guest_id', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['guest_id'] = $guest_id;

        return $this;
    }

    /**
     * Gets guest_name
     *
     * @return string|null
     */
    public function getGuestName(): ?string
    {
        return $this->container['guest_name'];
    }

    /**
     * Sets guest_name
     *
     * @param string|null $guest_name guest_name
     *
     * @return $this
     */
    public function setGuestName(?string $guest_name): static
    {
        if (is_null($guest_name)) {
            array_push($this->openAPINullablesSetToNull, 'guest_name');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('guest_name', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['guest_name'] = $guest_name;

        return $this;
    }

    /**
     * Gets reviewer_role
     *
     * @return string|null
     */
    public function getReviewerRole(): ?string
    {
        return $this->container['reviewer_role'];
    }

    /**
     * Sets reviewer_role
     *
     * @param string|null $reviewer_role Who wrote the review — `guest` (about the host/property) or `host` (about the guest).
     *
     * @return $this
     */
    public function setReviewerRole(?string $reviewer_role): static
    {
        if (is_null($reviewer_role)) {
            throw new InvalidArgumentException('non-nullable reviewer_role cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['reviewer_role'] = $reviewer_role;

        return $this;
    }

    /**
     * Gets rating
     *
     * @return float|null
     */
    public function getRating(): ?float
    {
        return $this->container['rating'];
    }

    /**
     * Sets rating
     *
     * @param float|null $rating Overall rating on the platform's scale (typically 1..5). May be `null` for review types that lack a numeric overall score.
     *
     * @return $this
     */
    public function setRating(?float $rating): static
    {
        if (is_null($rating)) {
            array_push($this->openAPINullablesSetToNull, 'rating');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('rating', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['rating'] = $rating;

        return $this;
    }

    /**
     * Gets categories
     *
     * @return \Repull\Model\ReviewCategory[]|null
     */
    public function getCategories(): ?array
    {
        return $this->container['categories'];
    }

    /**
     * Sets categories
     *
     * @param \Repull\Model\ReviewCategory[]|null $categories categories
     *
     * @return $this
     */
    public function setCategories(?array $categories): static
    {
        if (is_null($categories)) {
            throw new InvalidArgumentException('non-nullable categories cannot be null');
        }
        $this->container['categories'] = $categories;

        return $this;
    }

    /**
     * Gets public_review
     *
     * @return string|null
     */
    public function getPublicReview(): ?string
    {
        return $this->container['public_review'];
    }

    /**
     * Sets public_review
     *
     * @param string|null $public_review Public-facing review text shown on the listing page.
     *
     * @return $this
     */
    public function setPublicReview(?string $public_review): static
    {
        if (is_null($public_review)) {
            array_push($this->openAPINullablesSetToNull, 'public_review');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('public_review', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['public_review'] = $public_review;

        return $this;
    }

    /**
     * Gets private_feedback
     *
     * @return string|null
     */
    public function getPrivateFeedback(): ?string
    {
        return $this->container['private_feedback'];
    }

    /**
     * Sets private_feedback
     *
     * @param string|null $private_feedback Private feedback the reviewer sent only to the host.
     *
     * @return $this
     */
    public function setPrivateFeedback(?string $private_feedback): static
    {
        if (is_null($private_feedback)) {
            array_push($this->openAPINullablesSetToNull, 'private_feedback');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('private_feedback', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['private_feedback'] = $private_feedback;

        return $this;
    }

    /**
     * Gets is_reviewee_recommended
     *
     * @return bool|null
     */
    public function getIsRevieweeRecommended(): ?bool
    {
        return $this->container['is_reviewee_recommended'];
    }

    /**
     * Sets is_reviewee_recommended
     *
     * @param bool|null $is_reviewee_recommended Did the reviewer recommend the reviewee? Used for guest-side reviews.
     *
     * @return $this
     */
    public function setIsRevieweeRecommended(?bool $is_reviewee_recommended): static
    {
        if (is_null($is_reviewee_recommended)) {
            array_push($this->openAPINullablesSetToNull, 'is_reviewee_recommended');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('is_reviewee_recommended', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['is_reviewee_recommended'] = $is_reviewee_recommended;

        return $this;
    }

    /**
     * Gets response
     *
     * @return \Repull\Model\ReviewResponse|null
     */
    public function getResponse(): ?\Repull\Model\ReviewResponse
    {
        return $this->container['response'];
    }

    /**
     * Sets response
     *
     * @param \Repull\Model\ReviewResponse|null $response response
     *
     * @return $this
     */
    public function setResponse(?\Repull\Model\ReviewResponse $response): static
    {
        if (is_null($response)) {
            array_push($this->openAPINullablesSetToNull, 'response');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('response', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['response'] = $response;

        return $this;
    }

    /**
     * Gets reply_status
     *
     * @return string|null
     */
    public function getReplyStatus(): ?string
    {
        return $this->container['reply_status'];
    }

    /**
     * Sets reply_status
     *
     * @param string|null $reply_status Booking.com: where the reply in `response` stands in Booking.com's moderation — `pending` (sent, awaiting Booking.com's approval; guests do not see it yet), `published` (approved, shown on Booking.com) or `rejected` (Booking.com rejected it; send the edited text with `POST /v1/reviews/{id}/reply`). Booking.com gives no reason per rejected reply. Kept current by the review sync. `null` when there is no reply, or on channels that publish replies without moderation.
     *
     * @return $this
     */
    public function setReplyStatus(?string $reply_status): static
    {
        if (is_null($reply_status)) {
            array_push($this->openAPINullablesSetToNull, 'reply_status');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('reply_status', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['reply_status'] = $reply_status;

        return $this;
    }

    /**
     * Gets reply_status_at
     *
     * @return \DateTime|null
     */
    public function getReplyStatusAt(): ?\DateTime
    {
        return $this->container['reply_status_at'];
    }

    /**
     * Sets reply_status_at
     *
     * @param \DateTime|null $reply_status_at When Booking.com recorded `replyStatus`: the approval time for `published`, the time the reply was sent for `pending` and `rejected`. `null` when `replyStatus` is.
     *
     * @return $this
     */
    public function setReplyStatusAt(?\DateTime $reply_status_at): static
    {
        if (is_null($reply_status_at)) {
            array_push($this->openAPINullablesSetToNull, 'reply_status_at');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('reply_status_at', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['reply_status_at'] = $reply_status_at;

        return $this;
    }

    /**
     * Gets submitted_at
     *
     * @return \DateTime|null
     */
    public function getSubmittedAt(): ?\DateTime
    {
        return $this->container['submitted_at'];
    }

    /**
     * Sets submitted_at
     *
     * @param \DateTime|null $submitted_at submitted_at
     *
     * @return $this
     */
    public function setSubmittedAt(?\DateTime $submitted_at): static
    {
        if (is_null($submitted_at)) {
            array_push($this->openAPINullablesSetToNull, 'submitted_at');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('submitted_at', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['submitted_at'] = $submitted_at;

        return $this;
    }

    /**
     * Gets updated_at
     *
     * @return \DateTime|null
     */
    public function getUpdatedAt(): ?\DateTime
    {
        return $this->container['updated_at'];
    }

    /**
     * Sets updated_at
     *
     * @param \DateTime|null $updated_at updated_at
     *
     * @return $this
     */
    public function setUpdatedAt(?\DateTime $updated_at): static
    {
        if (is_null($updated_at)) {
            array_push($this->openAPINullablesSetToNull, 'updated_at');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('updated_at', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['updated_at'] = $updated_at;

        return $this;
    }

    /**
     * Gets expires_at
     *
     * @return \DateTime|null
     */
    public function getExpiresAt(): ?\DateTime
    {
        return $this->container['expires_at'];
    }

    /**
     * Sets expires_at
     *
     * @param \DateTime|null $expires_at When the review window closes (Airbnb has a 14-day window after checkout).
     *
     * @return $this
     */
    public function setExpiresAt(?\DateTime $expires_at): static
    {
        if (is_null($expires_at)) {
            array_push($this->openAPINullablesSetToNull, 'expires_at');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('expires_at', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['expires_at'] = $expires_at;

        return $this;
    }

    /**
     * Gets hidden
     *
     * @return bool|null
     */
    public function getHidden(): ?bool
    {
        return $this->container['hidden'];
    }

    /**
     * Sets hidden
     *
     * @param bool|null $hidden hidden
     *
     * @return $this
     */
    public function setHidden(?bool $hidden): static
    {
        if (is_null($hidden)) {
            throw new InvalidArgumentException('non-nullable hidden cannot be null');
        }
        $this->container['hidden'] = $hidden;

        return $this;
    }

    /**
     * Gets language
     *
     * @return string|null
     */
    public function getLanguage(): ?string
    {
        return $this->container['language'];
    }

    /**
     * Sets language
     *
     * @param string|null $language Detected language (ISO 639-1) of the review body.
     *
     * @return $this
     */
    public function setLanguage(?string $language): static
    {
        if (is_null($language)) {
            array_push($this->openAPINullablesSetToNull, 'language');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('language', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['language'] = $language;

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


