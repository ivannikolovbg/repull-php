<?php
/**
 * ReservationMessageUpdatedPayload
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
 * ReservationMessageUpdatedPayload Class Doc Comment
 *
 * @description Payload for &#x60;reservation.message.updated&#x60;: a message was edited on the channel. &#x60;body&#x60; is the new text; &#x60;previousBody&#x60; what it replaced. Read receipts and reactions do not fire it: they have their own events, &#x60;reservation.message.read&#x60; and &#x60;reservation.message.reaction&#x60;.
 * @package  Repull
 * @author   OpenAPI Generator team
 * @link     https://openapi-generator.tech
 * @implements ArrayAccess<string, mixed>
 */
class ReservationMessageUpdatedPayload implements ModelInterface, ArrayAccess, JsonSerializable
{
    public const DISCRIMINATOR = null;

    /**
     * The original name of the model.
     *
     * @var string
     */
    protected static string $openAPIModelName = 'ReservationMessageUpdatedPayload';

    /**
     * Array of property to type mappings. Used for (de)serialization
     *
     * @var array<string, string>
     */
    protected static array $openAPITypes = [
        'hotel_id' => 'string',
        'reservation_id' => 'int',
        'thread_id' => 'string',
        'external_thread_id' => 'string',
        'listing_id' => 'int',
        'channel' => 'string',
        'message_id' => 'string',
        'external_message_id' => 'string',
        'confirmation_code' => 'string',
        'from' => '\Repull\Model\ReservationMessageUpdatedPayloadFrom',
        'body' => 'string',
        'previous_body' => 'string',
        'edited_at' => '\DateTime',
        'sent_at' => '\DateTime',
        'direction' => 'string',
        'sender_type' => 'string',
        'sender_name' => 'string',
        'sender_avatar' => 'string',
        'translated_body' => 'string',
        'attachments' => '\Repull\Model\ConversationMessageAttachment[]',
        'is_automated' => 'bool',
        'ai_generated' => 'bool',
        'status' => 'string',
        'revision' => '\DateTime'
    ];

    /**
     * Array of property to format mappings. Used for (de)serialization
     *
     * @var array<string, string|null>
     */
    protected static array $openAPIFormats = [
        'hotel_id' => null,
        'reservation_id' => null,
        'thread_id' => null,
        'external_thread_id' => null,
        'listing_id' => null,
        'channel' => null,
        'message_id' => null,
        'external_message_id' => null,
        'confirmation_code' => null,
        'from' => null,
        'body' => null,
        'previous_body' => null,
        'edited_at' => 'date-time',
        'sent_at' => 'date-time',
        'direction' => null,
        'sender_type' => null,
        'sender_name' => null,
        'sender_avatar' => 'uri',
        'translated_body' => null,
        'attachments' => null,
        'is_automated' => null,
        'ai_generated' => null,
        'status' => null,
        'revision' => 'date-time'
    ];

    /**
     * Array of nullable properties. Used for (de)serialization
     *
     * @var array<string, bool>
     */
    protected static array $openAPINullables = [
        'hotel_id' => true,
        'reservation_id' => true,
        'thread_id' => false,
        'external_thread_id' => true,
        'listing_id' => true,
        'channel' => false,
        'message_id' => false,
        'external_message_id' => true,
        'confirmation_code' => true,
        'from' => false,
        'body' => false,
        'previous_body' => false,
        'edited_at' => false,
        'sent_at' => false,
        'direction' => false,
        'sender_type' => true,
        'sender_name' => true,
        'sender_avatar' => true,
        'translated_body' => true,
        'attachments' => false,
        'is_automated' => false,
        'ai_generated' => false,
        'status' => true,
        'revision' => true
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
        'hotel_id' => 'hotelId',
        'reservation_id' => 'reservationId',
        'thread_id' => 'threadId',
        'external_thread_id' => 'externalThreadId',
        'listing_id' => 'listingId',
        'channel' => 'channel',
        'message_id' => 'messageId',
        'external_message_id' => 'externalMessageId',
        'confirmation_code' => 'confirmationCode',
        'from' => 'from',
        'body' => 'body',
        'previous_body' => 'previousBody',
        'edited_at' => 'editedAt',
        'sent_at' => 'sentAt',
        'direction' => 'direction',
        'sender_type' => 'senderType',
        'sender_name' => 'senderName',
        'sender_avatar' => 'senderAvatar',
        'translated_body' => 'translatedBody',
        'attachments' => 'attachments',
        'is_automated' => 'isAutomated',
        'ai_generated' => 'aiGenerated',
        'status' => 'status',
        'revision' => 'revision'
    ];

    /**
     * Array of attributes to setter functions (for deserialization of responses)
     *
     * @var array<string, string>
     */
    protected static array $setters = [
        'hotel_id' => 'setHotelId',
        'reservation_id' => 'setReservationId',
        'thread_id' => 'setThreadId',
        'external_thread_id' => 'setExternalThreadId',
        'listing_id' => 'setListingId',
        'channel' => 'setChannel',
        'message_id' => 'setMessageId',
        'external_message_id' => 'setExternalMessageId',
        'confirmation_code' => 'setConfirmationCode',
        'from' => 'setFrom',
        'body' => 'setBody',
        'previous_body' => 'setPreviousBody',
        'edited_at' => 'setEditedAt',
        'sent_at' => 'setSentAt',
        'direction' => 'setDirection',
        'sender_type' => 'setSenderType',
        'sender_name' => 'setSenderName',
        'sender_avatar' => 'setSenderAvatar',
        'translated_body' => 'setTranslatedBody',
        'attachments' => 'setAttachments',
        'is_automated' => 'setIsAutomated',
        'ai_generated' => 'setAiGenerated',
        'status' => 'setStatus',
        'revision' => 'setRevision'
    ];

    /**
     * Array of attributes to getter functions (for serialization of requests)
     *
     * @var array<string, string>
     */
    protected static array $getters = [
        'hotel_id' => 'getHotelId',
        'reservation_id' => 'getReservationId',
        'thread_id' => 'getThreadId',
        'external_thread_id' => 'getExternalThreadId',
        'listing_id' => 'getListingId',
        'channel' => 'getChannel',
        'message_id' => 'getMessageId',
        'external_message_id' => 'getExternalMessageId',
        'confirmation_code' => 'getConfirmationCode',
        'from' => 'getFrom',
        'body' => 'getBody',
        'previous_body' => 'getPreviousBody',
        'edited_at' => 'getEditedAt',
        'sent_at' => 'getSentAt',
        'direction' => 'getDirection',
        'sender_type' => 'getSenderType',
        'sender_name' => 'getSenderName',
        'sender_avatar' => 'getSenderAvatar',
        'translated_body' => 'getTranslatedBody',
        'attachments' => 'getAttachments',
        'is_automated' => 'getIsAutomated',
        'ai_generated' => 'getAiGenerated',
        'status' => 'getStatus',
        'revision' => 'getRevision'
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

    public const DIRECTION_INBOUND = 'inbound';
    public const DIRECTION_OUTBOUND = 'outbound';

    /**
     * Gets allowable values of the enum
     *
     * @return string[]
     */
    public static function getDirectionAllowableValues()
    {
        return [
            self::DIRECTION_INBOUND,
            self::DIRECTION_OUTBOUND,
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
        $this->setIfExists('hotel_id', $data ?? [], null);
        $this->setIfExists('reservation_id', $data ?? [], null);
        $this->setIfExists('thread_id', $data ?? [], null);
        $this->setIfExists('external_thread_id', $data ?? [], null);
        $this->setIfExists('listing_id', $data ?? [], null);
        $this->setIfExists('channel', $data ?? [], null);
        $this->setIfExists('message_id', $data ?? [], null);
        $this->setIfExists('external_message_id', $data ?? [], null);
        $this->setIfExists('confirmation_code', $data ?? [], null);
        $this->setIfExists('from', $data ?? [], null);
        $this->setIfExists('body', $data ?? [], null);
        $this->setIfExists('previous_body', $data ?? [], null);
        $this->setIfExists('edited_at', $data ?? [], null);
        $this->setIfExists('sent_at', $data ?? [], null);
        $this->setIfExists('direction', $data ?? [], null);
        $this->setIfExists('sender_type', $data ?? [], null);
        $this->setIfExists('sender_name', $data ?? [], null);
        $this->setIfExists('sender_avatar', $data ?? [], null);
        $this->setIfExists('translated_body', $data ?? [], null);
        $this->setIfExists('attachments', $data ?? [], null);
        $this->setIfExists('is_automated', $data ?? [], null);
        $this->setIfExists('ai_generated', $data ?? [], null);
        $this->setIfExists('status', $data ?? [], null);
        $this->setIfExists('revision', $data ?? [], null);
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

        $allowedValues = self::getDirectionAllowableValues();
        if (!is_null($this->container['direction']) && !in_array($this->container['direction'], $allowedValues, true)) {
            $invalidProperties[] = sprintf(
                "invalid value '%s' for 'direction', must be one of '%s'",
                $this->container['direction'],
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
     * @param string|null $hotel_id Booking.com only: the hotel (property) id of the conversation's listing. Absent on other channels. A Booking.com Extranet login can cover several hotels, so use this to route the message.
     *
     * @return $this
     */
    public function setHotelId(?string $hotel_id): static
    {
        if (is_null($hotel_id)) {
            array_push($this->openAPINullablesSetToNull, 'hotel_id');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('hotel_id', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['hotel_id'] = $hotel_id;

        return $this;
    }

    /**
     * Gets reservation_id
     *
     * @return int|null
     */
    public function getReservationId(): ?int
    {
        return $this->container['reservation_id'];
    }

    /**
     * Sets reservation_id
     *
     * @param int|null $reservation_id reservation_id
     *
     * @return $this
     */
    public function setReservationId(?int $reservation_id): static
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
     * Gets thread_id
     *
     * @return string|null
     */
    public function getThreadId(): ?string
    {
        return $this->container['thread_id'];
    }

    /**
     * Sets thread_id
     *
     * @param string|null $thread_id The Repull conversation id (numeric, as a string), for `GET /v1/conversations/{id}`.
     *
     * @return $this
     */
    public function setThreadId(?string $thread_id): static
    {
        if (is_null($thread_id)) {
            throw new InvalidArgumentException('non-nullable thread_id cannot be null');
        }
        $this->container['thread_id'] = $thread_id;

        return $this;
    }

    /**
     * Gets external_thread_id
     *
     * @return string|null
     */
    public function getExternalThreadId(): ?string
    {
        return $this->container['external_thread_id'];
    }

    /**
     * Sets external_thread_id
     *
     * @param string|null $external_thread_id external_thread_id
     *
     * @return $this
     */
    public function setExternalThreadId(?string $external_thread_id): static
    {
        if (is_null($external_thread_id)) {
            array_push($this->openAPINullablesSetToNull, 'external_thread_id');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('external_thread_id', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['external_thread_id'] = $external_thread_id;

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
     * Gets channel
     *
     * @return string|null
     */
    public function getChannel(): ?string
    {
        return $this->container['channel'];
    }

    /**
     * Sets channel
     *
     * @param string|null $channel channel
     *
     * @return $this
     */
    public function setChannel(?string $channel): static
    {
        if (is_null($channel)) {
            throw new InvalidArgumentException('non-nullable channel cannot be null');
        }
        $this->container['channel'] = $channel;

        return $this;
    }

    /**
     * Gets message_id
     *
     * @return string|null
     */
    public function getMessageId(): ?string
    {
        return $this->container['message_id'];
    }

    /**
     * Sets message_id
     *
     * @param string|null $message_id message_id
     *
     * @return $this
     */
    public function setMessageId(?string $message_id): static
    {
        if (is_null($message_id)) {
            throw new InvalidArgumentException('non-nullable message_id cannot be null');
        }
        $this->container['message_id'] = $message_id;

        return $this;
    }

    /**
     * Gets external_message_id
     *
     * @return string|null
     */
    public function getExternalMessageId(): ?string
    {
        return $this->container['external_message_id'];
    }

    /**
     * Sets external_message_id
     *
     * @param string|null $external_message_id external_message_id
     *
     * @return $this
     */
    public function setExternalMessageId(?string $external_message_id): static
    {
        if (is_null($external_message_id)) {
            array_push($this->openAPINullablesSetToNull, 'external_message_id');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('external_message_id', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['external_message_id'] = $external_message_id;

        return $this;
    }

    /**
     * Gets confirmation_code
     *
     * @return string|null
     */
    public function getConfirmationCode(): ?string
    {
        return $this->container['confirmation_code'];
    }

    /**
     * Sets confirmation_code
     *
     * @param string|null $confirmation_code confirmation_code
     *
     * @return $this
     */
    public function setConfirmationCode(?string $confirmation_code): static
    {
        if (is_null($confirmation_code)) {
            array_push($this->openAPINullablesSetToNull, 'confirmation_code');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('confirmation_code', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['confirmation_code'] = $confirmation_code;

        return $this;
    }

    /**
     * Gets from
     *
     * @return \Repull\Model\ReservationMessageUpdatedPayloadFrom|null
     */
    public function getFrom(): ?\Repull\Model\ReservationMessageUpdatedPayloadFrom
    {
        return $this->container['from'];
    }

    /**
     * Sets from
     *
     * @param \Repull\Model\ReservationMessageUpdatedPayloadFrom|null $from from
     *
     * @return $this
     */
    public function setFrom(?\Repull\Model\ReservationMessageUpdatedPayloadFrom $from): static
    {
        if (is_null($from)) {
            throw new InvalidArgumentException('non-nullable from cannot be null');
        }
        $this->container['from'] = $from;

        return $this;
    }

    /**
     * Gets body
     *
     * @return string|null
     */
    public function getBody(): ?string
    {
        return $this->container['body'];
    }

    /**
     * Sets body
     *
     * @param string|null $body The text after the edit.
     *
     * @return $this
     */
    public function setBody(?string $body): static
    {
        if (is_null($body)) {
            throw new InvalidArgumentException('non-nullable body cannot be null');
        }
        $this->container['body'] = $body;

        return $this;
    }

    /**
     * Gets previous_body
     *
     * @return string|null
     */
    public function getPreviousBody(): ?string
    {
        return $this->container['previous_body'];
    }

    /**
     * Sets previous_body
     *
     * @param string|null $previous_body The text before the edit.
     *
     * @return $this
     */
    public function setPreviousBody(?string $previous_body): static
    {
        if (is_null($previous_body)) {
            throw new InvalidArgumentException('non-nullable previous_body cannot be null');
        }
        $this->container['previous_body'] = $previous_body;

        return $this;
    }

    /**
     * Gets edited_at
     *
     * @return \DateTime|null
     */
    public function getEditedAt(): ?\DateTime
    {
        return $this->container['edited_at'];
    }

    /**
     * Sets edited_at
     *
     * @param \DateTime|null $edited_at When the edit was made, as the channel reports it. Also the event's `revision`.
     *
     * @return $this
     */
    public function setEditedAt(?\DateTime $edited_at): static
    {
        if (is_null($edited_at)) {
            throw new InvalidArgumentException('non-nullable edited_at cannot be null');
        }
        $this->container['edited_at'] = $edited_at;

        return $this;
    }

    /**
     * Gets sent_at
     *
     * @return \DateTime|null
     */
    public function getSentAt(): ?\DateTime
    {
        return $this->container['sent_at'];
    }

    /**
     * Sets sent_at
     *
     * @param \DateTime|null $sent_at When the message was first sent.
     *
     * @return $this
     */
    public function setSentAt(?\DateTime $sent_at): static
    {
        if (is_null($sent_at)) {
            throw new InvalidArgumentException('non-nullable sent_at cannot be null');
        }
        $this->container['sent_at'] = $sent_at;

        return $this;
    }

    /**
     * Gets direction
     *
     * @return string|null
     */
    public function getDirection(): ?string
    {
        return $this->container['direction'];
    }

    /**
     * Sets direction
     *
     * @param string|null $direction direction
     *
     * @return $this
     */
    public function setDirection(?string $direction): static
    {
        if (is_null($direction)) {
            throw new InvalidArgumentException('non-nullable direction cannot be null');
        }
        // (relax-enums.php) accept unknown enum values for forward compat
        $this->container['direction'] = $direction;

        return $this;
    }

    /**
     * Gets sender_type
     *
     * @return string|null
     */
    public function getSenderType(): ?string
    {
        return $this->container['sender_type'];
    }

    /**
     * Sets sender_type
     *
     * @param string|null $sender_type sender_type
     *
     * @return $this
     */
    public function setSenderType(?string $sender_type): static
    {
        if (is_null($sender_type)) {
            array_push($this->openAPINullablesSetToNull, 'sender_type');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('sender_type', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['sender_type'] = $sender_type;

        return $this;
    }

    /**
     * Gets sender_name
     *
     * @return string|null
     */
    public function getSenderName(): ?string
    {
        return $this->container['sender_name'];
    }

    /**
     * Sets sender_name
     *
     * @param string|null $sender_name sender_name
     *
     * @return $this
     */
    public function setSenderName(?string $sender_name): static
    {
        if (is_null($sender_name)) {
            array_push($this->openAPINullablesSetToNull, 'sender_name');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('sender_name', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['sender_name'] = $sender_name;

        return $this;
    }

    /**
     * Gets sender_avatar
     *
     * @return string|null
     */
    public function getSenderAvatar(): ?string
    {
        return $this->container['sender_avatar'];
    }

    /**
     * Sets sender_avatar
     *
     * @param string|null $sender_avatar Photo of the teammate who wrote the message, when one is on file. Always `null` for a guest's message: Airbnb, Booking.com and Vrbo do not share guest photos.
     *
     * @return $this
     */
    public function setSenderAvatar(?string $sender_avatar): static
    {
        if (is_null($sender_avatar)) {
            array_push($this->openAPINullablesSetToNull, 'sender_avatar');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('sender_avatar', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['sender_avatar'] = $sender_avatar;

        return $this;
    }

    /**
     * Gets translated_body
     *
     * @return string|null
     */
    public function getTranslatedBody(): ?string
    {
        return $this->container['translated_body'];
    }

    /**
     * Sets translated_body
     *
     * @param string|null $translated_body translated_body
     *
     * @return $this
     */
    public function setTranslatedBody(?string $translated_body): static
    {
        if (is_null($translated_body)) {
            array_push($this->openAPINullablesSetToNull, 'translated_body');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('translated_body', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['translated_body'] = $translated_body;

        return $this;
    }

    /**
     * Gets attachments
     *
     * @return \Repull\Model\ConversationMessageAttachment[]|null
     */
    public function getAttachments(): ?array
    {
        return $this->container['attachments'];
    }

    /**
     * Sets attachments
     *
     * @param \Repull\Model\ConversationMessageAttachment[]|null $attachments attachments
     *
     * @return $this
     */
    public function setAttachments(?array $attachments): static
    {
        if (is_null($attachments)) {
            throw new InvalidArgumentException('non-nullable attachments cannot be null');
        }
        $this->container['attachments'] = $attachments;

        return $this;
    }

    /**
     * Gets is_automated
     *
     * @return bool|null
     */
    public function getIsAutomated(): ?bool
    {
        return $this->container['is_automated'];
    }

    /**
     * Sets is_automated
     *
     * @param bool|null $is_automated is_automated
     *
     * @return $this
     */
    public function setIsAutomated(?bool $is_automated): static
    {
        if (is_null($is_automated)) {
            throw new InvalidArgumentException('non-nullable is_automated cannot be null');
        }
        $this->container['is_automated'] = $is_automated;

        return $this;
    }

    /**
     * Gets ai_generated
     *
     * @return bool|null
     */
    public function getAiGenerated(): ?bool
    {
        return $this->container['ai_generated'];
    }

    /**
     * Sets ai_generated
     *
     * @param bool|null $ai_generated ai_generated
     *
     * @return $this
     */
    public function setAiGenerated(?bool $ai_generated): static
    {
        if (is_null($ai_generated)) {
            throw new InvalidArgumentException('non-nullable ai_generated cannot be null');
        }
        $this->container['ai_generated'] = $ai_generated;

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
            array_push($this->openAPINullablesSetToNull, 'status');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('status', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['status'] = $status;

        return $this;
    }

    /**
     * Gets revision
     *
     * @return \DateTime|null
     */
    public function getRevision(): ?\DateTime
    {
        return $this->container['revision'];
    }

    /**
     * Sets revision
     *
     * @param \DateTime|null $revision Same as `editedAt`.
     *
     * @return $this
     */
    public function setRevision(?\DateTime $revision): static
    {
        if (is_null($revision)) {
            array_push($this->openAPINullablesSetToNull, 'revision');
        } else {
            $nullablesSetToNull = $this->getOpenAPINullablesSetToNull();
            $index = array_search('revision', $nullablesSetToNull);
            if ($index !== FALSE) {
                unset($nullablesSetToNull[$index]);
                $this->setOpenAPINullablesSetToNull($nullablesSetToNull);
            }
        }
        $this->container['revision'] = $revision;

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


