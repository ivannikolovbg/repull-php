# Changelog

All notable changes to the Repull PHP SDK are documented here.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 0.2.128 — 2027-01-01

- Airbnb booking settings: `instantBook.guestCategory` uses Airbnb's own values, `everyone`, `well_reviewed_guests` and `off`. A read returns `well_reviewed_guests` (was `experienced_guests_only`); a write still accepts the older `experienced_guests_only` and `recommended_guests_only`, which mean `well_reviewed_guests`. Same for Airbnb properties. Also picks up the other spec changes since the last release.

## 0.2.127 — 2027-01-01

- Vrbo house rules (`PUT /v1/channels/vrbo/listings/{id}/house-rules`): the request body declares its limits — every note at most 50 characters, `customRules` up to 3 rules of 1–150 characters, `maxGuests` / `maxAdults` 1–99, `minimumAge` 0–100. `vrbo.customRules` on listing content is now at most 150 characters per rule (was 500).
- `VrboCalendarJobQueued` (the `202` of a Vrbo-only calendar write) has an optional `warning` string, set when some nights were not written (e.g. nights after the end of the calendar, today + 1,095 days).
- Docs: current descriptions for the 1,095-day calendar horizon on calendar writes, the nightly `price` on Airbnb calendar reads, and the `fix` text of Vrbo refusals.

## 0.2.126 — 2026-12-31

- Docs: every example in the spec now uses made-up ids, confirmation codes, names and addresses (more real customer values had been copied into listing, reservation, conversation, message, review and channel-id examples). No change to any operation or schema shape.

## 0.2.125 — 2026-12-31

- Docs: the bundled OpenAPI snapshot uses made-up ids in examples (a real listing id had been copied into the `ListingPublishBookingAccepted` and listing-settings examples). No code changes.

## 0.2.124 — 2026-12-31

- Fix: batch rate-plan write models no longer re-declare `channels` or `ratePlanId` (the Booking.com-only rule is in the description).

## 0.2.123 — 2026-12-31

- Expedia rate plans: derived plans (`derived.kind` non_refundable | package, `alsoCreated`, `alreadyExisted`, `linkErrors`, catalog `derived.available`), `pricingModel` on rate plans, and per-guest `occupancyPrices` for Expedia rate plans on `PUT /v1/availability/{propertyId}`; errors `no_refundable_parent`, `derived_not_available`, `pricing_model_not_supported`.

## 0.2.122 — 2026-12-30

- Card vault: list/get/delete cards, one-time reveal link, workspace settings (`cardVault`), `card` on reservations, card-vault webhook events; `ratePlan.mealPlan` on reservations.

## 0.2.121 — 2026-12-30

- Listing settings: new `sameDayCutoff` (same-day booking cut-off, e.g. `{"time": "20:00"}` = no same-day bookings after 8 PM) on `GET` and `PATCH /v1/listings/{id}/settings`, top level and per channel (Expedia, Airbnb, Booking.com) — vanio-repull-api#1220.

## 0.2.120 — 2026-12-30

- Regenerated from the live spec (automated spec refresh).

## 0.2.119 — 2026-12-29

New endpoints:

- Seasonal rule groups: save a set of seasonal pricing rules once and reuse it across listings. `GET/POST /v1/pricing/seasonal-rule-groups`, `GET/PUT/DELETE /v1/pricing/seasonal-rule-groups/{id}`.
- `PUT /v1/listings/{id}/pricing`: apply seasonal rule groups to a listing, or remove them.
- `GET /v1/listings/{id}/pricing/length-of-stay/prices` (beta): read back the length-of-stay prices Repull sent.
- `POST /v1/listings/{id}/pull/booking`: refresh a listing from Booking.com.
- `PUT` / `PATCH /v1/channels/expedia/listings/{id}/connectivity`: turn Expedia Rate Auto-Renewal off or on for a listing.

New fields and request shapes:

- `PUT /v1/availability/{propertyId}` accepts an `operations[]` list (several changes in one request) and channel-scoped changes.
- `POST /v1/connect/booking/verify` accepts several Booking.com hotels in one request (bulk claim) and returns a result per hotel.
- `airbnbStanding` on listings, properties and Airbnb connections.
- `reputation` and `reputationAtBooking` on a reservation's primary guest, and `reputation` on inquiry guests.
- `roomAccessibilityFeatures` on Airbnb listing rooms (`GET /v1/channels/airbnb/listings/{id}/rooms`).
- Airbnb alterations show the host payout before and after the change (`originalHostPayout`, `newHostPayout`).
- Expedia: property list items, promotions, and Expedia versions of the invalid-card and guest-misconduct reports.

Type changes (check your code if you compare these as numbers):

- `Transaction.reservationId` and `Transaction.listingId` are now strings.
- `promotionId` is now a string.
- Invalid-card and guest-misconduct report bodies are now one shape per channel (Booking.com or Expedia).

## 0.2.118 — 2026-12-28

- Regenerated from the live spec (automated spec refresh).

## 0.2.117 — 2026-12-27

- Availability writes (`PUT /v1/availability/{propertyId}`, `PATCH /v1/availability/batch`): a channel entry can be `status: "skipped"` with `skipReason` (`pms_write_policy_off`, `pms_calendar_write_unsupported`, `pms_link_inactive`), and `synced.skipped` counts them. `GET /v1/listings/{id}/calendar-sync`: the same three values in `offReason`.

## 0.2.116 — 2026-12-26

- New: `GET /v1/reservations/{id}/virtual-card`
- Regenerated from the live spec (automated spec refresh).

## 0.2.115 — 2026-12-26

- Regenerated from the live spec (automated spec refresh).

## 0.2.114 — 2026-12-25

- New: `GET /v1/listings/{id}/settings`
- New: `PATCH /v1/listings/{id}/settings`
- Listing settings: `getListingSettings` and `updateListingSettings` on `ListingsApi` with the `GetListingSettings200Response*` / `UpdateListingSettings*` models.
- Expedia: `calendar` on Expedia property summaries (`ExpediaPropertyCalendarAccess`) and per-property `properties` on the `account.calendar_access_changed` payload.
- Updated description of `policies.booking.advanceBooking` on `PUT /v1/listings/{id}/content`.
- Regenerated from the live spec.

## 0.2.113 — 2026-12-25

- New: `DELETE /v1/channels/airbnb/listings/{id}/seamless-entry`
- New: `GET /v1/channels/airbnb/listings/{id}/seamless-entry`
- New: `PUT /v1/channels/airbnb/listings/{id}/seamless-entry`
- Seamless Entry: `getAirbnbListingSeamlessEntry`, `updateAirbnbListingSeamlessEntry`, `disableAirbnbListingSeamlessEntry` and the `AirbnbSeamlessEntry*` models; `channelDetails.airbnb.seamlessEntry` on reservations; webhook event `airbnb.seamless_entry.disconnected`.
- Regenerated from the live spec.

## 0.2.112 — 2026-12-25

- New: `GET /v1/channels/airbnb/listings/{id}/optimize`
- New: `GET /v1/channels/airbnb/optimize`
- New: `POST /v1/channels/airbnb/listings/{id}/optimize/{opportunityId}`
- New: `POST /v1/channels/airbnb/optimize/bulk`
- Optimize for Airbnb: `getAirbnbListingOptimize`, `decideAirbnbOptimizeOpportunity`, `listAirbnbOptimizeOpportunities`, `bulkDecideAirbnbOptimizeOpportunities` and the `AirbnbOptimize*` models; webhook events `airbnb.optimize.opportunities_refreshed`, `airbnb.optimize.window_started`, `airbnb.optimize.window_ended`.
- New fields: `channelClosures` (`ChannelClosure`) on availability days, `channelDetails.airbnb.exclusiveForAirbnb` on reservations, new `keptClosed` reasons, `host` on the Airbnb and unified listing quality responses.
- Regenerated from the live spec.

## 0.2.111 — 2026-12-25

- New: `DELETE /v1/channels/booking/listings/{id}/photos`
- New: `GET /v1/channels/booking/listings/{id}/details`
- New: `GET /v1/channels/booking/listings/{id}/photos`
- New: `GET /v1/channels/booking/listings/{id}/quality`
- New: `GET /v1/channels/booking/listings/{id}/rooms`
- New: `GET /v1/listings/{id}/quality`
- New: `PATCH /v1/channels/booking/listings/{id}/photos`
- New: `POST /v1/channels/booking/listings/{id}/photos`
- New: `PUT /v1/channels/booking/listings/{id}/details`
- New: `PUT /v1/channels/booking/listings/{id}/photos/cover`
- New: `PUT /v1/channels/booking/listings/{id}/photos/order`
- New: `PUT /v1/channels/booking/listings/{id}/rooms`
- Regenerated from the live spec (automated spec refresh).

## 0.2.110 — 2026-12-24

Currency conversion for channel prices: `PUT /v1/listings/{id}/markups` accepts `fx` (`{ "enabled": true, "markupPct": 2 }`) to convert prices from the listing currency to the channel currency. Listing and markups reads carry `currency`, `channelCurrency` and `fx`. Booking.com setup (`create-property`) accepts `currency` and refuses one Booking.com does not allow for the country with `422 currency_not_allowed` (`valid_values`). Availability write results report per channel `currency`, `sourceCurrency`, `fxRate`, `fxRateDate`, `fxMarkupPct`, and `priceRefused` when a price was not sent because the currencies differ (`currency_mismatch` / `currency_conversion_unavailable`).

## 0.2.109 — 2026-12-23

- Regenerated from the live spec (automated spec refresh).

## 0.2.108 — 2026-12-22

One transactions ledger for every channel: `GET /v1/transactions` gains `account` / `account_id` (one connected account), `start_date` / `end_date` (filed date), `payout_id` (one payout and every line it paid), `confirmation_code` (every row for one reservation) and `include_total`; `platform` adds `expedia`. Each row carries `account` and channel-specific `details` (`airbnb`, `booking`, `vrbo`, `expedia`); the page carries `dataFreshness`. New `POST /v1/transactions/refresh` reads the ledger from the channels now (optional `platform`, `account`, `account_id`, `start_date`, `end_date`) and returns what happened to each account. See https://repull.dev/docs/api/transactions.

Newly deprecated (they keep working; responses carry `Deprecation: true` — see https://repull.dev/docs/channel-endpoints-migration): `GET`/`POST /v1/channels/airbnb/transactions`, `GET /v1/channels/booking/transactions`, `GET`/`POST /v1/channels/vrbo/transactions`, `GET /v1/channels/expedia/transactions`.

- Regenerated from the live spec (automated spec refresh).

## 0.2.107 — 2026-12-21

- Regenerated from the live spec (automated spec refresh).

## 0.2.106 — 2026-12-19

Unified availability and rates: new `GET /v1/availability` (many listings in one call: `listing_ids`, `source=channel`, `room_level`, `include`, `hotel_id`, `channel`), `GET /v1/availability/{propertyId}/jobs/{jobId}` and `GET`/`PUT /v1/listings/{id}/base-rates`. `PUT /v1/availability/{id}` gains the rate-plan write (`ratePlanId`, `occupancyPrices`, `minNightsArrival`/`maxNightsArrival`, `minAdvanceRes`/`maxAdvanceRes`, `closed`, `verify`, `currency`) and `channels: ["vrbo"]`; `PATCH /v1/availability/batch` takes `items[]`; `PATCH /v1/listings/{id}/rate-plans/{ratePlanId}` takes `occupancyRules`. The unified availability read gains `storedWindow`, `dataFreshness`, `fullStayRequired` and `source=channel`.

Newly deprecated (they keep working; responses carry `Deprecation: true` — see https://repull.dev/docs/channel-endpoints-migration): `GET`/`PUT /v1/channels/booking/availability`, `GET /v1/channels/airbnb/reservations`, `GET /v1/channels/airbnb/listings/{id}/availability`, `GET`/`PUT /v1/channels/vrbo/listings/{id}/availability`, `GET`/`PUT /v1/channels/vrbo/listings/{id}/rates`.

- Regenerated from the live spec (automated spec refresh).

## 0.2.105 — 2026-12-18

Booking.com review replies: reviews carry `replyStatus` (`pending`, `published`, `rejected`) and `replyStatusAt` — where the host's reply stands in Booking.com's moderation. `POST /v1/reviews/{id}/reply` returns them too; a review that already has a reply is `409 already_replied` carrying that reply, a score-only review is `422 reply_not_allowed`, a rejected reply is sent again as an edit (`409 reply_edit_unavailable` without an Extranet login), and a Booking.com refusal is `422 booking_rejected` with Booking.com's reason. See https://repull.dev/docs/reviews.

- Regenerated from the live spec (automated spec refresh).

## 0.2.104 — 2026-12-18

Listing content: `PUT /v1/listings/{id}/content` now declares every field it accepts — `space`, `guestAccess`, `interactionWithGuests`, `neighborhoodOverview`, `transit`, `notes`, `stayRules`, `checkinGuide`, `permits`; `details.propertySize`/`yearBuilt`/`numberOfFloors`/`listingFloor`/`directions`/`houseManual`/`wifiNetwork`/`wifiPassword`; `pricing.earlyBirdDays`/`earlyBirdDiscount`/`lastMinuteDays`/`lastMinuteDiscount`; `policies.damageDeposit`, `policies.petFee`, `policies.booking.copyFees`. Also carries the Vrbo-only `vrbo` object on listing content, `followUp` on the Vrbo publish job and the extra `sections` values on `POST /v1/listings/{id}/publish/vrbo`.

- Regenerated from the live spec (automated spec refresh).

## 0.2.103 — 2026-12-18

Booking.com setup: rename a property (`PATCH /v1/channels/booking/properties/{id}`); read a room's occupancy and bathrooms (`GET …/rooms/{roomId}`) and change them with the room rename (`maxGuests`, `maxAdults`, `maxChildren`, `bathrooms`, `bathroomDetails`); a rate plan's Booking.com pricing type (`pricingType`, `maxOccupancy`, `confirm` on `PATCH /v1/listings/{id}/rate-plans/{ratePlanId}`); `create-property` on `POST /v1/channels/booking/setup` takes the name, category, occupancy, rooms, advance booking, pricing type and accepted payment types; `PUT /v1/listings/{id}/content` takes `occupancy.maxAdults`/`maxChildren`/`bathroomDetails` and `policies.booking.advanceBooking`. See https://repull.dev/docs/channels/booking/setup.

- New: `GET /v1/channels/booking/properties/{id}/rooms/{roomId}`
- New: `PATCH /v1/channels/booking/properties/{id}`
- Regenerated from the live spec (automated spec refresh).

## 0.2.102 — 2026-12-18

Booking.com host profile: read and set the host profile, photo, host messages and languages spoken, on one property or all. See https://repull.dev/docs/channels/booking/host-profile.

- New: `DELETE /v1/channels/booking/properties/{id}/host-profile/photo`
- New: `GET /v1/channels/booking/properties/{id}/host-profile`
- New: `PUT /v1/channels/booking/host-profile`
- New: `PUT /v1/channels/booking/properties/{id}/host-profile`
- New: `PUT /v1/channels/booking/properties/{id}/host-profile/photo`
- Regenerated from the live spec (automated spec refresh).

## 0.2.101 — 2026-12-17

- New: `POST /v1/connect/streamline/credentials` — connect Streamline VRS (Partner OLB) with the token key, token secret and distributor code.
- `GET /v1/quotes`: `pricingSource` can be `pms` (a live quote from the PMS that manages the listing) and the new `provider` field names that PMS.
- Regenerated from the live spec (automated spec refresh).

## 0.2.100 — 2026-12-17

- `GET /v1/billing` and `GET /v1/usage/tier`: `billingUnit` (`listing` or `room`) and `billable` (`unit`, `quantity`, `listings`, `rooms`); `GET /v1/billing?include=listings` adds `billable.byListing`.
- New: `GET /v1/listings/{id}/calendar-settings`
- New: `PATCH /v1/listings/{id}/calendar-settings`
- Regenerated from the live spec (automated spec refresh).

## 0.2.99 — 2026-12-16

- Find reservations by confirmation code: `listReservations(..., confirmation_code: ...)` (exact match on the channel's code). `confirmation_code2` (`confirmationCode`), `start_date` and `end_date` are deprecated aliases; they sit before `updated_since`, so pass `updated_since` / `include_total` by name.
- `getAvailability(..., number_of_days: ...)` — how many days to return from the start date.
- `PropertyAvailabilityDay`: `maxNights`, `closedToArrival`, `closedToDeparture`.
- `listBookingReservations`: documents 422 and 429 answers.
- Deprecated (`@deprecated`, still working): `listVrboReservations` (use `listReservations` with `platform=vrbo`) and the Expedia listing availability and rate-plan methods.
- Regenerated from the live spec.

## 0.2.98 — 2026-12-16

- Booking.com charges: remove a charge with configuration null; copy_fees on create-property; Booking.com-only pets (policies.booking.allowsPets).
- `PUT /v1/channels/booking/charges`: `charges` is now `UpdateBookingChargesRequestCharges` with `property_charges` / `room_charges` arrays (was an array); only the charge types named are changed.
- `POST /v1/channels/booking/setup` (`create-property`): `copy_fees` on `BookingSetupRequest` (default `true`).
- `PUT /v1/listings/{id}/content`: `policies.booking.allowsPets` (`ListingContentUpdateRequestPoliciesBooking`).
- Regenerated from the live spec.

## 0.2.97 — 2026-12-16

- Webhooks: `workspaceScope` (`all` | `attached`) — send events only to attached workspaces, e.g. to keep staging and production apart. An attached endpoint with no workspaces receives nothing.
- `POST /v1/webhooks/{id}/test` can answer 409 `workspace_not_attached` when the endpoint would not receive the event.
- Regenerated from the live spec.

## 0.2.96 — 2026-12-16

- Airbnb checkout requests: new `PUT /v1/channels/airbnb/listings/{id}/checkout-guide` sets what the guest is asked to do before leaving (`requestsBeforeCheckout`) and the lock-up step (`lockUp: { enabled, detail }`); send only the fields to change, `null` clears one. The answer is what Airbnb holds after the write, read back.
- `GET …/house-rules` and `GET …/checkout-guide` take `source` (`live` reads Airbnb now, default `stored`). House rules now carry `requestsDuringStay`, `localRules`, `quietHours`, `requestsSource` and `requestsSyncedAt`; the checkout guide carries `requestsBeforeCheckout` and `lockUp`.
- `PUT …/house-rules` takes either the listing-wide rules (`requestsDuringStay`, `localRules`, `quietHours`, …) or the written rules for one language.
- Regenerated from the live spec.

## 0.2.95 — 2026-12-16

- Booking.com rooms: rename a room (`PATCH /v1/channels/booking/properties/{id}/rooms/{roomId}`) and list the names it can take (`GET …/rooms/{roomId}/names`), without touching prices or availability.
- Regenerated from the live spec.

## 0.2.94 — 2026-12-16

- `GET /v1/channels/airbnb/reservations/{code}`: the reservation now carries `guestAirbnbId` at the top level, the guest's Airbnb user id as a string (the number in the guest's airbnb.com profile URL). Same value as `airbnb.guestAirbnbId`; `null` when Airbnb has not given it.
- Removed `senderAvatar` from messages (`GET /v1/conversations/{id}/messages`) and `guestAvatar` from reviews (`GET /v1/reviews`, `GET /v1/reviews/{id}`). The API never returned them: Airbnb, Booking.com and Vrbo do not share guest photos. `guestProfilePicture` on Airbnb reservations is always `null`, and `senderAvatar` on message webhooks is only set for a teammate's message.
- Regenerated from the live spec.

## 0.2.93 — 2026-12-16

- Workspaces: `active` on `GET /v1/workspaces` (`true`, `false`, `all`) is now sent only when you set it. Left out, the API lists active workspaces only (deactivated ones hidden since 2026-12-15), and a lookup by `externalRef` also finds a deactivated workspace. The previous release sent `active=true` by default, so an `externalRef` lookup missed deactivated workspaces.
- Regenerated from the live spec.

## 0.2.92 — 2026-12-15

- `GET /v1/channels/booking/properties/{id}/rooms`: each rate plan now carries `policyCode`, Booking.com's own cancellation policy code. `policy` is named from that code with the same names `GET /v1/listings/{id}/rate-plans` uses (`flexible`, `non_refundable`, …), never from Booking.com's label. `policyCode` is `null` when `source` is `mirror`.
- Regenerated from the live spec.

## 0.2.91 — 2026-12-15

- Rate plans (Booking.com and Expedia): `GET/POST /v1/listings/{id}/rate-plans`, `GET /v1/listings/{id}/rate-plans/catalog`, `GET/PATCH/DELETE /v1/listings/{id}/rate-plans/{ratePlanId}`. Covers standalone and derived plans (`adjustPercent` against a parent), meal plans, cancellation policies, linked listings, deactivate and reactivate. New schemas: `RatePlan`, `RatePlanCreateRequest`, `RatePlanUpdateRequest`, `RatePlanListResponse`, `RatePlanResponse`, `RatePlanCatalogResponse`.
- Length-of-stay pricing: `GET/PUT /v1/listings/{id}/pricing/length-of-stay` (discount tiers for Airbnb, Booking.com and Vrbo) and `PUT /v1/listings/{id}/pricing/length-of-stay/prices` (beta).
- `GET /v1/listings/{id}`: `capabilities.ratePlans` and `capabilities.pricing.lengthOfStay`.
- Regenerated from the live spec.

## 0.2.90 — 2026-12-15

- Webhooks: `workspaceIds` on `POST /v1/webhooks` and `PATCH /v1/webhooks/{id}`, returned on `WebhookSubscription`. Limits an endpoint to chosen workspaces (your own workspace id and/or sub-workspace ids from `GET /v1/workspaces`), so staging and production sub-workspaces can have separate endpoints. `null` = every workspace (the default).
- Regenerated from the live spec.

## 0.2.89 — 2026-12-15

- Airbnb promotions: `PATCH /v1/listings/{id}/promotions/{promotionId}` takes `blackoutDates` (`{ add, remove }`, new `PromotionBlackoutDatesChange`) to block dates on Airbnb's top-rated-guests and mobile-only promotions; `Promotion` now returns `blackoutDates` and `blackoutQuota` (exact used / available blackout days per year)
- `GET /v1/listings/{id}/promotions` takes `status` (`enabled` | `disabled` | `all`) to include disabled promotions
- `POST /v1/listings/promotions/bulk` gains action `update` (with `blackoutDates`)
- Reservations: exact promotion usage per booking — `ReservationMoneyLine.promotionId`, new `ReservationPromotionLine`, `ReservationHostFinancials.promotions`
- Regenerated from the live spec.

## 0.2.88 — 2026-12-15

- New: `GET/PUT /v1/channels/airbnb/listings/{id}/contracts` (`get_airbnb_listing_contract`, `set_airbnb_listing_contract_reasons`) and `PUT/DELETE /v1/channels/airbnb/listings/{id}/contracts/{locale}` (`upload_airbnb_listing_contract`, `delete_airbnb_listing_contract`) — upload rental agreements to Airbnb listings per language, and follow Airbnb's review of each file
- New webhook: `listing.contract.status_changed`
- Regenerated from the live spec (automated spec refresh).

## 0.2.87 — 2026-12-15

- New: `GET /v1/channels/airbnb/listings/{id}/content-reviews` (`get_airbnb_content_reviews`) — what Airbnb flagged in a listing's house rules and checkout requests, with the exact text (`annotations`, `endIndex` inclusive) and how to fix it; `fieldTypes`, `source=live`
- `GET /v1/channels/airbnb/listings/{id}/house-rules` and `…/checkout-guide` carry `contentReview`
- New webhook: `listing.content_review.status_changed`
- Regenerated from the live spec (automated spec refresh).

## 0.2.86 — 2026-12-15

- New: `POST /v1/channels/airbnb/setup` (`airbnb_setup`) — create, add or link rooms, unlink, activate and delete Airbnb multi-unit properties
- New: `GET` / `PUT /v1/channels/airbnb/properties/{id}`
- New: `GET` / `POST` / `PATCH` / `DELETE /v1/channels/airbnb/properties/{id}/photos`
- `POST /v1/listings/{id}/publish/airbnb` accepts `airbnbPropertyId`; hotels carry `status` and `hostId`
- Regenerated from the live spec (automated spec refresh).

## 0.2.85 — 2026-12-14

- New: `GET /v1/reservations/guest-misconduct-categories`
- New: `POST /v1/reservations/{id}/guest-misconduct`
- New: `POST /v1/reservations/{id}/invalid-card`
- New: `POST /v1/reservations/{id}/no-show`
- Regenerated from the live spec (automated spec refresh).

## 0.2.84 — 2026-12-14

- Regenerated from the live spec (automated spec refresh).

## 0.2.83 — 2026-12-13

- Regenerated from the live spec (automated spec refresh).

## 0.2.82 — 2026-12-09

- Regenerated from the live spec (automated spec refresh).

## 0.2.81 — 2026-12-08

- Regenerated from the live spec: `syncEnabled` removed from the Airbnb and Booking.com listing-map requests (`map_airbnb_listing`, `map_booking_room`); the API ignores it if sent.
- Regenerated from the live spec (automated spec refresh).

## 0.2.80 — 2026-12-07

- Regenerated from the live spec: `ConnectionsApi::startConnectionImport()` (`POST /v1/connections/{id}/imports`) now documents PMS connections (Hostaway, Guesty, Smoobu and the rest): the `full` and `listings` scopes, PMS connection handles for `id`, and `replacedImportId` for PMS imports. The `202` body now has its own model (`StartConnectionImport202Response`). No method signature changes.

## 0.2.79 — 2026-12-06

- Regenerated from the live spec (automated spec refresh).

## 0.2.78 — 2026-12-05

- New: transaction rows (Airbnb, Vrbo and `/v1/transactions`) carry `collapsedLineCount` — on a `type: "inactive_listings"` row, how many lines on listings that are not billed it stands for.
- New: `payout.statementUnavailableReason` on transactions (`covers_inactive_listings`) says why a payout has no statement.
- New: `403 ListingInactive` on `GET /v1/transactions/{id}/statement`, `GET /v1/channels/airbnb/resolutions/{id}`, and `GET`/`DELETE` on `/v1/unit-blocks/{id}` and `/v1/group-holds/{id}` when the record belongs to an inactive listing.
- New: `PUT /v1/usage/spend-cap`
- Regenerated from the live spec (automated spec refresh).

## 0.2.77 — 2026-12-04

- Regenerated from the live spec (automated spec refresh).

## 0.2.76 — 2026-12-03

- Fixed: Expedia listing ids are strings, matching the API (`listingId`, `unitListingIds`, `rateSourceListingId` on the Expedia listing routes; `listingIds`, `rateSourceListingId` on Expedia property room types).
- Regenerated from the live spec.

## 0.2.75 — 2026-12-02

- New: **Expedia (beta)** — `ExpediaApi`: the Partner Central connection and Connect sign-in, properties and room types, listing sections (photos, amenities, policies, fees, rate plans), rates and availability, reservations, guest messages, reviews and payments, and publishing a listing to Expedia.
- New: listing markups take `expedia` (with `propertyId`).
- Regenerated from the live spec.

## 0.2.74 — 2026-12-02

- New: several units in one booking — `units` (`ReservationUnitLine[]`: `listingId`, optional `unitId`, `quantity`, per-line guests) and `groupHoldId` on `ReservationCreateRequest` (`POST /v1/reservations`); `ReservationCreateResponse::getReservations()` lists every reservation created.
- New: unit blocks — `HotelsApi::listUnitBlocks()`, `createUnitBlock()`, `getUnitBlock()`, `deleteUnitBlock()` (`/v1/unit-blocks`, `/v1/unit-blocks/{id}`); models `UnitBlock`, `UnitBlockCreateRequest`.
- New: group holds — `HotelsApi::listGroupHolds()`, `createGroupHold()`, `getGroupHold()`, `deleteGroupHold()` (`/v1/group-holds`, `/v1/group-holds/{id}`); models `GroupHold`, `GroupHoldCreateRequest`, `InventoryDeleted`.
- New: `inventory` (`InventoryCapabilities`) on `ListingCapabilities`, `ReservationCapabilities` and `ConnectStatusCapabilities`.
- Regenerated from the live spec.

## 0.2.73 — 2026-12-02

- New: `pricingSource` (`website` | `listing`) on `Quote` from `QuotesApi::getQuote()` (`Quote::getPricingSource()`, constants `PRICING_SOURCE_WEBSITE` / `PRICING_SOURCE_LISTING`). A workspace with no booking website now gets a quote priced from the listing's own rates, fees and taxes (`pricingSource: listing`) instead of `422 quote_unavailable`. `websiteId` is now nullable (null for a listing-based quote).
- `getQuote()`: `$guests` no longer defaults to `1`; omit it to price the stay without a capacity check.
- Regenerated from the live spec.

## 0.2.72 — 2026-12-01

- New: `country` (ISO 3166-1 alpha-2) and `address` (`PostalAddress`) on the reservation's `primaryGuest` (`ReservationPrimaryGuest::getCountry()` / `getAddress()`). Both nullable; Booking.com reports them for the booker.
- Regenerated from the live spec.

## 0.2.71 — 2026-12-01

- New: `POST /v1/reservations/{id}/confirm` — confirm (reinstate) a reservation cancelled in Repull; `confirmedIn` on `reservation.updated`.
- Regenerated from the live spec (automated spec refresh).

## 0.2.70 — 2026-12-01

- Cancel a channel booking in Repull only (`scope: "repull"` on reservations cancel); `cancelledIn` on `reservation.cancelled`.
- Regenerated from the live spec (automated spec refresh).

## 0.2.69 — 2026-12-01

- Regenerated from the live spec (automated spec refresh).

## 0.2.68 — 2026-11-30

- New: `GET /v1/sandbox`
- New: `POST /v1/sandbox`
- Regenerated from the live spec (automated spec refresh).

## 0.2.67 — 2026-11-28

- Removed (no longer in the API): `POST /v1/migrations/channex`
- Regenerated from the live spec (automated spec refresh).

## 0.2.66 — 2026-11-27

- Regenerated from the live spec (automated spec refresh).

## 0.2.65 — 2026-11-26

- Regenerated from the live spec (automated spec refresh).

## 0.2.64 — 2026-11-24

- New: tiket.com channel — 16 operations: properties and room types, rates / availability / restrictions read and write (by property or by listing, read back after every write), reservations as tiket.com sent them, content, room mapping, full calendar sync and property setup; `POST /v1/listings/{id}/publish/tiket`; and the tiket.com Connect steps (claim a Hotel ID, list rooms, map rooms). New `TiketApi` (`listTiketProperties`, `getTiketProperty`, `listTiketPropertyRooms`, `getTiketAvailability`, `updateTiketAvailability`, `getTiketListingPricing`, `updateTiketListingPricing`, `listTiketReservations`, `getTiketContent`, `mapTiketListings`, `syncTiket`, `tiketSetup`); `ListingsApi::publishListingTiket`; `ConnectApi::verifyTiketClaim`, `listTiketConnectRooms`, `mapTiketConnectRooms`.
- `Reservation.source` / `platform` and `GET /v1/properties?channel=` accept `tiket`.
- tiket.com children rates are paused at tiket.com's request: a rates write that includes `childPrices` returns 422 and nothing is sent.
- Fix: the `Reservation` source / platform value for Booking.com is `booking` (was `booking.com`, which the API never returns); the constants are now `Reservation::SOURCE_BOOKING` / `Reservation::PLATFORM_BOOKING` (were `…_BOOKING_COM`).
- Docs: tiket.com room type codes (`room_booking_id` from the tiket.com Connect rooms list) are free-form strings, kept exactly as tiket.com sends them.

## 0.2.63 — 2026-11-24

- Regenerated from the live spec (automated spec refresh).

## 0.2.62 — 2026-11-24

- New: `HospitableWebhook` schema and a `webhook` field on `Connection`, `ConnectStatus` and the `POST /v1/connect/hospitable/credentials` response: the URL the host adds in Hospitable for instant updates.
- Regenerated from the live spec (automated spec refresh).

## 0.2.61 — 2026-11-24

- Regenerated from the live spec (automated spec refresh).

## 0.2.60 — 2026-11-23

- New: `GET /v1/connect/pricelabs/session`
- New: `POST /v1/connect/pricelabs/key`
- Regenerated from the live spec (automated spec refresh).

## 0.2.59 — 2026-11-22

- New: `DELETE /v1/channels/vrbo/offers`
- New: `GET /v1/channels/airbnb/listings/{id}/cancellation`
- New: `GET /v1/channels/airbnb/listings/{id}/fees`
- New: `GET /v1/channels/airbnb/listings/{id}/house-rules`
- New: `GET /v1/channels/airbnb/listings/{id}/location`
- New: `GET /v1/channels/airbnb/listings/{id}/taxes`
- New: `GET /v1/channels/vrbo/listings/{id}/settings`
- New: `GET /v1/channels/vrbo/messaging`
- New: `GET /v1/channels/vrbo/messaging/{threadId}`
- New: `GET /v1/channels/vrbo/messaging/{threadId}/messages`
- New: `GET /v1/channels/vrbo/offers`
- New: `GET /v1/channels/vrbo/reviews`
- New: `POST /v1/channels/vrbo/messaging/{threadId}/messages`
- New: `POST /v1/channels/vrbo/offers`
- New: `POST /v1/listings/{id}/pull/vrbo`
- New: `PUT /v1/channels/airbnb/listings/{id}/cancellation`
- New: `PUT /v1/channels/airbnb/listings/{id}/fees`
- New: `PUT /v1/channels/airbnb/listings/{id}/house-rules`
- New: `PUT /v1/channels/vrbo/reviews/{id}`
- Regenerated from the live spec (automated spec refresh).

## 0.2.58 — 2026-11-21

Vrbo bookings on Airbnb's reservation endpoints: `GET /v1/channels/vrbo/reservations/{code}` (the booking as Vrbo shows it; `options=cancel|change|decline` for Vrbo's choices), `POST /v1/channels/vrbo/reservations/{code}` (accept, decline, cancel, extra charge, refund — `preview: true` returns Vrbo's own preview) and `POST /v1/channels/vrbo/alterations` (dates, times, guests, pets, price). `POST /v1/reviews/{id}/guest-review` also rates Vrbo guests (same body; Vrbo takes the ratings, not the text). The Vrbo payout ledger: `GET /v1/channels/vrbo/transactions` (every deposit with the bookings it paid, scheduled payouts) and `POST` to refresh it.

## 0.2.57 — 2026-11-21

Vrbo listing content on the Airbnb endpoints' names and verbs: `descriptions` (every language, `locale`), `details`, `permits`, `checkin-guide`, `checkout-guide`, `safety-disclosures`; photos (add, caption / move, delete, cover, order) and rooms (add, update, delete) as separate calls; the listing itself with its actions (push, unlist, relist, delete), `listings/map`, the Vrbo-only calendar (`availability`) and `connection`. Reads answer `{ data, dataFreshness }` from Repull's copy. The old section names (`description`, `property`, `registration`, `welcome-guide`, `translations`) are gone.

- New: `GET /v1/channels/vrbo/connection`
- New: `POST /v1/channels/vrbo/listings/map`
- New: `GET /v1/channels/vrbo/listings/{id}`
- New: `POST /v1/channels/vrbo/listings/{id}`
- New: `GET /v1/channels/vrbo/listings/{id}/availability`
- New: `PUT /v1/channels/vrbo/listings/{id}/availability`
- New: `GET /v1/channels/vrbo/listings/{id}/checkin-guide`
- New: `PUT /v1/channels/vrbo/listings/{id}/checkin-guide`
- New: `GET /v1/channels/vrbo/listings/{id}/checkout-guide`
- New: `DELETE /v1/channels/vrbo/listings/{id}/descriptions`
- New: `GET /v1/channels/vrbo/listings/{id}/descriptions`
- New: `PUT /v1/channels/vrbo/listings/{id}/descriptions`
- New: `GET /v1/channels/vrbo/listings/{id}/details`
- New: `PUT /v1/channels/vrbo/listings/{id}/details`
- New: `GET /v1/channels/vrbo/listings/{id}/permits`
- New: `PUT /v1/channels/vrbo/listings/{id}/permits`
- New: `DELETE /v1/channels/vrbo/listings/{id}/photos`
- New: `PATCH /v1/channels/vrbo/listings/{id}/photos`
- New: `POST /v1/channels/vrbo/listings/{id}/photos`
- New: `PUT /v1/channels/vrbo/listings/{id}/photos/cover`
- New: `PUT /v1/channels/vrbo/listings/{id}/photos/order`
- New: `DELETE /v1/channels/vrbo/listings/{id}/rooms`
- New: `POST /v1/channels/vrbo/listings/{id}/rooms`
- New: `GET /v1/channels/vrbo/listings/{id}/safety-disclosures`
- New: `PUT /v1/channels/vrbo/listings/{id}/safety-disclosures`
- Removed: `GET /v1/channels/vrbo/listings/{id}/description`
- Removed: `PUT /v1/channels/vrbo/listings/{id}/description`
- Removed: `PUT /v1/channels/vrbo/listings/{id}/photos`
- Removed: `GET /v1/channels/vrbo/listings/{id}/property`
- Removed: `PUT /v1/channels/vrbo/listings/{id}/property`
- Removed: `GET /v1/channels/vrbo/listings/{id}/registration`
- Removed: `PUT /v1/channels/vrbo/listings/{id}/registration`
- Removed: `GET /v1/channels/vrbo/listings/{id}/translations`
- Removed: `PUT /v1/channels/vrbo/listings/{id}/translations`
- Removed: `GET /v1/channels/vrbo/listings/{id}/welcome-guide`
- Removed: `PUT /v1/channels/vrbo/listings/{id}/welcome-guide`

## 0.2.56 — 2026-11-21

- Fix: a `\DateTime` passed to a date query parameter (e.g. `start`/`end` on `getVrboListingRates`, `from`/`to` on `getReservationSummary`, `updated_since` on `listConversations`) threw "Object of class DateTime could not be converted to string" before the request was sent. `format: date` parameters now send `Y-m-d`; `format: date-time` sends the configured date-time format. Fixed in the generator templates (`templates/`).
- Fix: fields that take a boolean, number or string (Vrbo amenity and registration values, Vrbo pet `maxWeight`, Airbnb room amenity `value`, Airbnb check-in `start`/`end`, and others) are now typed `mixed` and send the plain value. They were empty wrapper classes that could not hold a value and serialised to `{}`; those wrapper classes are removed. Fixed in the generator input (`scripts/prepare-spec.php`).
- Tests: `tests/RequestSerializationTest.php` asserts the exact request (method, path, query, JSON body) for these calls.

## 0.2.55 — 2026-11-21

- New: `DELETE /v1/channels/vrbo/listings/{id}/videos`
- New: `GET /v1/channels/vrbo/listings/{id}/additional-info`
- New: `GET /v1/channels/vrbo/listings/{id}/amenities`
- New: `GET /v1/channels/vrbo/listings/{id}/booking-settings`
- New: `GET /v1/channels/vrbo/listings/{id}/cancellation`
- New: `GET /v1/channels/vrbo/listings/{id}/content`
- New: `GET /v1/channels/vrbo/listings/{id}/description`
- New: `GET /v1/channels/vrbo/listings/{id}/fees`
- New: `GET /v1/channels/vrbo/listings/{id}/house-rules`
- New: `GET /v1/channels/vrbo/listings/{id}/location`
- New: `GET /v1/channels/vrbo/listings/{id}/payment-terms`
- New: `GET /v1/channels/vrbo/listings/{id}/photos`
- New: `GET /v1/channels/vrbo/listings/{id}/pricing`
- New: `GET /v1/channels/vrbo/listings/{id}/property`
- New: `GET /v1/channels/vrbo/listings/{id}/protection`
- New: `GET /v1/channels/vrbo/listings/{id}/rates`
- New: `GET /v1/channels/vrbo/listings/{id}/registration`
- New: `GET /v1/channels/vrbo/listings/{id}/rooms`
- New: `GET /v1/channels/vrbo/listings/{id}/story`
- New: `GET /v1/channels/vrbo/listings/{id}/taxes`
- New: `GET /v1/channels/vrbo/listings/{id}/translations`
- New: `GET /v1/channels/vrbo/listings/{id}/videos`
- New: `GET /v1/channels/vrbo/listings/{id}/welcome-guide`
- New: `POST /v1/channels/vrbo/listings/{id}/videos`
- New: `PUT /v1/channels/vrbo/listings/{id}/additional-info`
- New: `PUT /v1/channels/vrbo/listings/{id}/amenities`
- New: `PUT /v1/channels/vrbo/listings/{id}/booking-settings`
- New: `PUT /v1/channels/vrbo/listings/{id}/cancellation`
- New: `PUT /v1/channels/vrbo/listings/{id}/description`
- New: `PUT /v1/channels/vrbo/listings/{id}/fees`
- New: `PUT /v1/channels/vrbo/listings/{id}/house-rules`
- New: `PUT /v1/channels/vrbo/listings/{id}/location`
- New: `PUT /v1/channels/vrbo/listings/{id}/payment-terms`
- New: `PUT /v1/channels/vrbo/listings/{id}/photos`
- New: `PUT /v1/channels/vrbo/listings/{id}/pricing`
- New: `PUT /v1/channels/vrbo/listings/{id}/property`
- New: `PUT /v1/channels/vrbo/listings/{id}/protection`
- New: `PUT /v1/channels/vrbo/listings/{id}/rates`
- New: `PUT /v1/channels/vrbo/listings/{id}/registration`
- New: `PUT /v1/channels/vrbo/listings/{id}/rooms`
- New: `PUT /v1/channels/vrbo/listings/{id}/story`
- New: `PUT /v1/channels/vrbo/listings/{id}/taxes`
- New: `PUT /v1/channels/vrbo/listings/{id}/translations`
- New: `PUT /v1/channels/vrbo/listings/{id}/welcome-guide`
- Regenerated from the live spec (automated spec refresh).

## 0.2.54 — 2026-11-20

- Regenerated from the live spec (automated spec refresh).

## 0.2.53 — 2026-11-19

- New: `GET /v1/listings/{id}/ical`
- Regenerated from the live spec (automated spec refresh).

## 0.2.52 — 2026-11-18

- Regenerated from the live spec (automated spec refresh).

## 0.2.51 — 2026-11-17

- Regenerated from the live spec (automated spec refresh).

## 0.2.50 — 2026-11-16

- Regenerated from the live spec (automated spec refresh).

## 0.2.49 — 2026-11-15

- Regenerated from the live spec (automated spec refresh).

## 0.2.48 — 2026-11-13

- New: `POST /v1/connections/{id}/imports`
- Regenerated from the live spec (automated spec refresh).

## 0.2.47 — 2026-11-12

- New: `POST /v1/workspaces/{workspaceId}/deactivate`
- New: `POST /v1/workspaces/{workspaceId}/reactivate`
- Regenerated from the live spec (automated spec refresh).

## 0.2.46 — 2026-11-12

- Regenerated from the live spec (automated spec refresh).

## 0.2.45 — 2026-11-11

- Message webhooks (`reservation.message.received`, `reservation.message.sent`, `reservation.message.updated`) now type every field they deliver: `externalThreadId`, `listingId`, `channel`, `messageId`, `externalMessageId`, `confirmationCode`, `direction`, `senderType`, `senderName`, `senderAvatar`, `translatedBody`, `isAutomated`, `aiGenerated`, `status` and `revision`. `threadId` is the numeric conversation id as a string (the old example showed `thr_…`); `reservationId` can be null.
- Regenerated from the live spec.

## 0.2.44 — 2026-11-11

- New: `GET /v1/reservations/summary` (`get_reservation_summary`) — bookings, nights, revenue, payout, average nightly rate, occupancy and cancellations for a period, optionally grouped by `month`, `listing` and/or `channel`. `as_of` gives a like-for-like pace comparison with last year.
- Reservation `listingName`: the listing's name next to its id, on list, get and reservation webhooks.
- Regenerated from the live spec (also picks up the latest listing, markup and message changes).

## 0.2.43 — 2026-11-08

- Booking.com: `PUT /v1/channels/booking/availability` with `type: "derived-pricing"` now has a typed item, `BookingDerivedPricingUpdate`: `roomId`, `rateId`, `leadingOccupancy` and `occupancies[]` (`BookingOccupancyRule`: `persons`, `additional` or `percentage`, `round`). The response is `BookingDerivedPricingWriteResponse`, with the rules read back from Booking.com. A restriction-only `availability` write returns `BookingRestrictionWriteResponse`, which includes a read-back.
- Booking.com restrictions: `maxStay`/`maxStayArrival` are 0–90 and `minStay`/`minStayArrival` are 0–91. A value outside that range returns `422 restriction_out_of_range`.
- `GET /v1/channels/booking/properties/{id}/rooms`: rates carry `occupancyPricing`. Verification reports carry `rowsOmitted`. Regenerated from the live spec.

## 0.2.42 — 2026-11-06

- Conversations: `POST /v1/conversations/{id}/messages` takes an optional `account` — on Airbnb, send as exactly that connected account (the listing's owner or one of its co-hosts). Never swapped for another account: if it is disconnected or not on the listing, nothing is sent and the error says why.
- Conversations and listings carry `airbnbAccess` (new `AirbnbAccess` model): `defaultAccount` — the account that sends when none is named — and `accounts[]` with `account`, `name`, `role` (owner/cohost), `state` (connected/disconnected/never_connected) and `disconnectedAt`. Regenerated from the live spec.

## 0.2.41 — 2026-11-05

- Listings: `GET /v1/listings/{id}` returns `latitude` and `longitude` — the map pin in decimal degrees, as strings (null when the listing has no coordinates).
- Conversations: `account` is now documented on `GET /v1/conversations/{id}`. Regenerated from the live spec.

## 0.2.40 — 2026-11-03

- Availability: each day on a listing with units (Cloudbeds/Mews room type, Guesty multi-unit listing) carries `units: [{ id, available }]` — which unit is free that night.
- Listings: `parent` on a unit of a Guesty multi-unit listing; `units[].listingId` (the unit's own listing).

## 0.2.39 — 2026-11-03

- Channel health `status` can now be `unknown`: the health numbers could not be read at that moment (HTTP 200, `message` gives the reason). Regenerated from the live spec.

## [0.2.38] - 2026-10-31

### Added
- `Reservation::getAccessCodes()` (`ReservationAccessCode[]`): door codes from the PMS's lock manager (Guesty Locks Manager) — `code`, `type` (`guest` / `backup` / `other`), `status`, `validFrom`, `validUntil`, `locks`, `source`, `updatedAt`. `null` when codes are not read for the reservation.
- `Reservation::getPmsReservationId()`: the PMS's own reservation id (e.g. Guesty `_id`).
- `ListingChannel::getAccount()`: which connected account each listing channel belongs to; `account.disconnected` payloads carry the account's `listings`.
- `ConnectApi::submitCiirusCredentials()` (`POST /v1/connect/ciirus`).

### Changed
- Regenerated from the live spec.

## [0.2.37] - 2026-10-23

### Added
- Listing expansions on `ListingsApi::listListings()` / `getListing()`: pass `$include = 'rooms,policies,rules,pricing,fees,taxes,photos'` (comma-separated, combinable with `content` / `details`). `Listing` gains `getRooms()` (`ListingRoom[]`), `getPolicies()` (`ListingPolicies`), `getRules()` (`ListingRules`), `getPricing()` (`ListingPricingSettings`), `getFees()` (`ListingFee[]`), `getTaxes()` (`ListingTax[]`) and `getPhotos()` (`ListingContentPhoto[]`). Fees and taxes carry `chargedPer` (`ChargePer`: `stay`, `night`, `guest`, `guest_night`); rules carry `allowsBookingRequests` and `instantBook`.

### Changed
- Regenerated from the live spec (also picks up `POST /v1/migrations/channex` and the `booking.unacknowledged`, `channel.degraded`, `channel.sync.failed` and `reservation.thread.assigned` webhook events).

## [0.2.36] - 2026-10-22

### Added
- `Property::getAddressDetails()` (`PostalAddress`) on list/get properties: `line1`, `line2`, `city`, `state`, `postalCode`, `countryCode`. `line2` carries the apartment / unit number. The existing `address` string and `city` are unchanged.
- `ListingAddress` gains `line1`, `line2`, `state`, `postalCode`, `countryCode` next to `street` and `city`.

### Changed
- Regenerated from the live spec (also picks up the Plum Guide channel hidden until certified, and `calendar.updated` removed from webhook events).

## [0.2.35] - 2026-10-16

### Added
- Listing promotions — Airbnb and Booking.com in one model: `PromotionsApi` (`listListingPromotions`, `createListingPromotion`, `getListingPromotion`, `updateListingPromotion`, `deleteListingPromotion`, `refreshListingPromotions`, `getListingPromotionCatalog`, `bulkListingPromotions`). Guide: https://repull.dev/docs/promotions
- `listing.updated` area `promotions`.
- `ReservationMoneyLine::getPromotionType()` on discount lines produced by an Airbnb promotion.

## [0.2.34] - 2026-10-16

### Added
- Account import status: `Connection.import` carries each connected account's latest import run, and `GET /v1/connections/{id}/imports` lists an account's runs (`AccountImport`, `AccountImportStage`, `AccountImportCounts`). New webhook events `account.import.started`, `account.import.completed` and `account.import.failed`.
- Airbnb resolutions: `GET` and `POST /v1/channels/airbnb/resolutions`, `GET /v1/channels/airbnb/resolutions/{id}` (`Resolution`).
- `GET /v1/transactions/{id}/statement`.

Regenerated from the live spec.

## [0.2.33] - 2026-10-14

Regenerated against the live `https://api.repull.dev/openapi.json`:

- Reservations (`Reservation` and the `ReservationWebhookObject` on every `reservation.*` webhook) now carry `conversationId`, `externalThreadId` and `inquiryId`: the conversation the booking belongs to (the same id from inquiry through pre-approval to the confirmed booking) and the inquiry it came from.
- Reservations also carry `guestNotes`: what the guest wrote with the booking (on Booking.com, the estimated arrival time and special requests).
- Picks up any other spec changes since the previous release.

## [0.2.32] - 2026-10-13

Regenerated against the live `https://api.repull.dev/openapi.json`:

- New `GET /v1/hotels` and `GET /v1/hotels/{id}`: hotels and their room types, with room counts. Listings carry `kind`, `hotel` and `unitCount`.
- New `GET /v1/workspaces`: the customer workspaces your account has opened (`Workspace`).
- New `GET /v1/billing`: plan, request limits, usage this period and `manageUrl`. `POST /v1/billing` takes `plan` and returns `checkoutUrl`.
- `POST /v1/connect` accepts `includeRequestOnly`, so the picker also lists PMSs available on request.
- Zeevou and RentalReady Connect callbacks.

## [0.2.31] - 2026-10-03

Regenerated against the live `https://api.repull.dev/openapi.json`. Spec examples no longer use real reservation, host or listing data: sample confirmation codes, host names and listing names are now fictional (`HMEXAMPLE1`, `Casey`, `Lakeview Loft`). No API changes.

## [0.2.30] - 2026-10-03

Regenerated against the live `https://api.repull.dev/openapi.json` — the PMS API surface for connected Guesty and Hostaway accounts:

- New `GuestsApi::updateGuest()` (`PATCH /v1/guests/{id}`, body `GuestUpdateRequest`, returns `GuestUpdateResponse`, optional `$idempotency_key`): change a guest's `firstName`, `lastName`, `email`, `phone` or `language`. A guest linked to a connected PMS is changed there first; `getPms()` lists each PMS written to.
- `GuestCreateRequest::setProvider()`: also create the guest in a connected PMS; `GuestCreateResponse::getPms()` carries the PMS's guest id (`externalId`).
- New `PmsCapabilities` model, returned as `capabilities.pms` on `Listing` (`GET /v1/listings/{id}`) and `ConnectStatus` (`GET /v1/connect/{provider}`): review replies, request accept/decline and pre-approval, listing content sections, guest create/update, message channel and attachments, calendar writes, payments and tasks.
- `Review::getPms()` and the review reply response's `pms`: the PMS a review was read from, and the PMS the reply went through.
- `ListingContentUpdateResponse::getPms()`: per-section outcome when a PMS manages the listing.
- `SendMessageRequest::setChannel()` accepts a PMS's own channel names on PMS-relayed conversations (no longer an enum).
- The guest contact model is now generated as `GuestUpdateResponseContactsInner` (same shape, shared by create and update); `GuestCreateResponseContactsInner` is gone.

## [0.2.29] - 2026-10-03

Regenerated against the live `https://api.repull.dev/openapi.json`:

- New `Repull\Api\ConnectApi::submitTrackCredentials()` (`POST /v1/connect/track/credentials`, with `SubmitTrackCredentialsRequest` / `SubmitTrackCredentialsRequestCredentials`): connect a Track (TRACK Hospitality Software) account with `domain`, `api_key`, `api_secret` and optional `key_type` (`server` / `channel`), `auth_mode` (`hmac` / `basic`), `hmac_realm`, `secret_is_base64`, `payment_type_id`, `move_reason_id`.
- New `ConnectApi::recheckBookingExtranetLogin()` (`POST /v1/connect/booking-extranet-login/recheck`) and `ConnectApi::resumeConnect()` (`GET /v1/connect/resume`).
- Track listed in the per-PMS reservation write tables.

## [0.2.28] - 2026-10-02

Regenerated against the live `https://api.repull.dev/openapi.json`:

- New `Repull\Api\ReservationsApi::quoteReservation()` (`POST /v1/reservations/quote`, with `ReservationQuoteRequest` / `ReservationQuoteResponse`): price a stay and check availability in the PMS without booking. `getAvailable() === false` is an answer; read `getRestrictions()`.
- `ReservationCreateRequest` (used by `createReservation()`) gains the PMS booking fields `adults`, `children`, `notes`, `total_price`, `unit_id`, `status` (`confirmed` / `tentative`), `send_confirmation_email`.
- Reservation write responses (create / update / cancel) carry a `pms` block describing what the PMS did with the write.
- `capabilities.reservations` on listing and connection responses (`create`, `change`, `cancel`, `quote`…).
- Connections expose `action` and `fixUrl`; Smoobu credentials accept `apiSecret`; new error codes (`pms_not_linked`, `pms_write_unsupported`, …).

**Type change (patch release):** reservation, listing and guest ids on reservation write responses (`id`, `listingId`, `guestId`) are now typed as strings, where they were integers. The API returns them as strings; code that treated them as integers must convert.

## [0.2.22] - 2026-09-25

Regenerated against the live `https://api.repull.dev/openapi.json`:

- `GET /v1/listings/{id}/markups` and `PUT /v1/listings/{id}/markups` — a listing's markup per channel (Airbnb per listing, Booking.com per property), as a percentage; prices are re-sent to the channel on change.
- The `markup` field on Airbnb connections and Booking.com properties is documented as a fraction (`"0.35"` = +35%).
- `/v1/properties` is documented as the older name for `/v1/listings`.

## [0.2.21] - 2026-09-25

Regenerated against the live `https://api.repull.dev/openapi.json`:

- `Reservation.statusDetail` now says how every `cancelled` reservation ended: `declined`, `request_expired`, `request_voided`, `verification_failed`, `hold_voided`, `cancelled_by_guest`, `cancelled_by_host`, `cancelled_by_platform` — the same on `GET /v1/reservations` and in reservation webhooks.

## [0.2.20] - 2026-09-24

Regenerated against the live `https://api.repull.dev/openapi.json` (210 operations):

- `POST /v1/channels/booking/listings/map` — map a Booking.com room to a listing with an API key; the property's reservations import automatically.
- `/v1/channels/booking/content` rebuilt on Booking.com's Property Management APIs — types `photos`, `facilities`, `description`, `settings`, `policies`, `licences`, `checkin_methods`, `contacts`.
- `/v1/channels/booking/setup` — `check-readiness` and `advance` return `blockers`; `create-property` accepts `contact`.
- `PUT /v1/listings/{id}/content` — `rooms` (with beds) and `checkoutTasks`; `weeklyDiscount`/`monthlyDiscount` are percentages.
- `GET /v1/channels/booking/availability` and `…/listings/{id}/pricing` read per room by default.

## [0.2.19] - 2026-09-24

Regenerated against the live `https://api.repull.dev/openapi.json` (202 → 209 operations).

### Added
- **Repull Migrate** — `Repull\Api\MigrateApi`: `listMigrations`, `getMigration`, `getMigrationReport`,
  `getMigrationChannelMap`, `runMigrationImport`, `checkMigrationCutover`, `cutoverMigration`, `deleteMigration`.
- `createConnectSession` accepts `purpose: 'migrate'`, `workspace`, `copy` and `scope`; the session returns `workspaceId`.
- `migration.completed` / `migration.failed` webhook events; child-workspace events carry `workspaceId`.
- `ConnectProvider::getMigrationCapabilities()`.

### Changed
- Airbnb permits write takes Airbnb's submission shape (`flow_slug` + `answers` keyed by `answer_key`).

### Removed
- `getAtlasHealth` (endpoint retired).

## [0.2.18] - 2026-09-23

### Added
Regenerated against the live spec (199 → 202 operations, none removed):
- **Market state** — `ListingsApi::takeListingOnline` / `takeListingOffline` (`POST /v1/listings/{id}/online|offline`). Takes a listing off sale, or puts it back, on every connected channel in one call. Not the same as deactivating in Repull: going offline stops the listing taking bookings but leaves billing, plan limits and API access untouched; `active: false` does the opposite. The answer is per channel item — check each `ChannelMarketStateItem::getOk()`, because channels fail independently and a partial result is the ordinary outcome. Models: `ListingMarketStateRequest`, `ListingMarketStateResponse`, `ChannelMarketStateItem`.
- **Booking.com unlist / relist** — `BookingComApi::bookingPropertyAction` (`POST /v1/channels/booking/properties/{id}`; `id` is a Repull listing id, not a hotel id). Booking.com has no unlist, so `unlist` closes the mapped room across the forward window and `relist` re-syncs the true calendar rather than opening everything — genuinely blocked dates stay blocked. Pass `hotelId` when the listing maps to several properties or the call is refused with `409 ambiguous_booking_mapping` and nothing is written. Models: `BookingPropertyActionRequest`, `BookingPropertyActionResponse`.
- **Booking.com setup actions** — `POST /v1/channels/booking/setup` gains `create-property`, `add-room`, `add-unit`, `advance`.
- **Listing address + room type on create** — `ListingCreateRequest` gains `roomTypeCategory`, `propertyTypeCategory`, `postalCode` (plus the `zipcode` alias); `ListingContentUpdateRequestAddress` gains `state` and `postalCode`. Airbnb refuses to activate a listing that has not stated a room type.
- **Publish diagnostics** — `ListingPublishStatusChannel::getPushError()` (the channel's own reason for the last failed push, verbatim), `ListingPublishStatusConnection::getLockedFields()`, and `ListingPublishStatusResponse::getAddressReadiness()` (`ListingAddressReadiness`).
- **Publish results** — new `BookingPublishResult` / `BookingPublishSectionError`; `AirbnbPublishResult` gains `live` and `warnings`. `published: true` with `live: false` is a real and common outcome — content landed but activation never ran; `warnings` says why. Absent is not `false`.
- **Errors** — the error envelope gains `previous_code`.

### Changed
- `ListingPublishResponse` is now `ListingPublishBookingResponse` (the model behind `POST /v1/listings/{id}/publish/booking`); the old class name is gone.

## [0.2.17] - 2026-09-22

### Added
Regenerated against the live spec (191 → 199 operations, none removed):
- **Inquiries** — `ConversationsApi::listInquiries` (`GET /v1/inquiries`; `status` defaults to `open`, `all` for every state).
- **Pre-approval** — `ConversationsApi::preapproveConversation` (`POST /v1/conversations/{id}/pre-approval`, optional `blockInstantBooking`).
- **Special offers** — `ConversationsApi::createConversationSpecialOffer` / `getConversationSpecialOffer` / `withdrawConversationSpecialOffer` (`POST`/`GET`/`DELETE /v1/conversations/{id}/special-offers[/{offerId}]`), plus `AirbnbApi::getAirbnbOffer` (`GET /v1/channels/airbnb/offers?offerId=`).
- **Booking requests** — `ReservationsApi::acceptReservationRequest` / `declineReservationRequest` (`POST /v1/reservations/{id}/accept|decline`).
- **Message attachments** — `SendMessageRequest::setAttachments()` (1–5 `SendMessageAttachment`s by public `https://` URL) on `ConversationsApi::sendConversationMessage`; the response carries `SentAttachment`s.
- **Webhooks** — `WebhookEventType` gains `reservation.request.created`, `reservation.request.updated`, `inquiry.created`, `inquiry.updated`; models `ReservationRequestCreatedEvent`, `ReservationRequestUpdatedEvent`, `InquiryCreatedEvent`, `InquiryUpdatedEvent`, `InquiryWebhookObject`.
- `Reservation` gains `statusDetail` (`request_expired`) and `respondBy`.

### Changed
- `AirbnbApi::airbnbReservationAction($code, $airbnb_reservation_action_request, ?$idempotency_key)` — the spec now declares the action body the API always required, and the method returns `AirbnbReservationAction200Response`.
- `AirbnbApi::createAirbnbOffer` gains an optional `$idempotency_key` and now returns a typed `GetAirbnbOffer200Response`; `withdrawAirbnbOffer` and `sendAirbnbMessage` also return typed responses instead of `null`.
- `AirbnbApi::listAirbnbThreadMessages` gains optional `$cursor` / `$all` and returns `ListAirbnbThreadMessages200Response`.
- Callers passing `$contentType` positionally to those methods must move it after the new optional arguments.

## [0.2.16] - 2026-09-18

### Added
Regenerated against the live spec (175 → 191 operations, 16 new):
- **Airbnb listing content write surface.** `AirbnbApi` gains matched get/set pairs for every content section Airbnb accepts writes on:
  - `getAirbnbBookingSettings` / `updateAirbnbBookingSettings` (`GET`/`PUT /v1/channels/airbnb/listings/{id}/booking-settings`) — cancellation policy (incl. non-refundable), instant book, advance notice, booking window, check-in/check-out windows, preparation time.
  - `getAirbnbListingDetails` / `updateAirbnbListingDetails` (`.../details`) — property type, room type, quiet hours, check-in method.
  - `listAirbnbListingPermits` / `updateAirbnbListingPermits` (`.../permits`).
  - `listAirbnbListingSafetyDisclosures` / `updateAirbnbListingSafetyDisclosures` (`.../safety-disclosures`).
  - `updateAirbnbListingPhoto` (`PATCH .../photos`), `reorderAirbnbListingPhotos` (`PUT .../photos/order`), `setAirbnbListingCoverPhoto` (`PUT .../photos/cover`).
  - `updateAirbnbListingRoom` (`PUT .../rooms`), `updateAirbnbListingAmenities` (`PUT .../amenities`), `updateAirbnbListingDescription` (`PUT .../descriptions`, per-locale).
  - Every write response carries a typed publish result (`lockedFields` — fields Airbnb won't let this API change).
  - ~50 new request/response models back these calls (e.g. `UpdateAirbnbBookingSettingsRequest*`, `AirbnbListingDetailsWriteRequest*`, `AirbnbPermitsWriteRequest*`, `AirbnbSafetyDisclosuresWriteRequest`, `UpdateAirbnbListingRoomRequest*`, `UpdateAirbnbListingAmenitiesRequest*`, `AirbnbDescriptionWriteRequest*`, `AirbnbPublishResult`, `AirbnbContentWriteResponse`).
- **`AirbnbApi::cancelAirbnbAlteration`** (`POST /v1/channels/airbnb/alterations/{id}/cancel`) — cancel a pending alteration Repull created (`AirbnbAlterationCreateRequest` renamed, see Breaking below).
- **`ListingsApi::pullListingFromAirbnb`** (`POST /v1/listings/{id}/pull/airbnb`) — force a refresh from Airbnb for one or more content sections. New `ListingPullAirbnbRequest` (`sections[]`) and `ListingPullResponse` (`listingId`, `channel`, `connectionId`, `externalId`, `refreshedFromChannel`, `sections[]`, `pulledAt`, `nextPullAvailableAt`, `minIntervalSeconds`).
- **`?include=thumbnail`** on `GET /v1/listings`, `GET /v1/properties`, and the Airbnb listing/connection list-and-detail endpoints — adds `thumbnailUrl` to each row (`Listing`, `AirbnbListing`) without a second request; the only expansion that also applies to inactive listings.
- **`?account_id=`** query param on `listAirbnbAlterations`, `listAirbnbListings`, `listAirbnbReservations`, `listAirbnbReviews`, `listAirbnbThreads` — scope results to one connected Airbnb account.
- **`AirbnbDataFreshness::$accounts`** (`AirbnbAccountFreshness[]`) — per-account freshness/staleness, alongside the existing aggregate fields.
- **`AirbnbConnection`** gains `accountId`, `accountName`, `hostName`, `syncCategory`, and `lockedFields[]`.
- **`AirbnbListingActionRequest::$action`** gains `unlist` / `relist` (`ACTION_UNLIST`, `ACTION_RELIST`) — take a live Airbnb listing down / bring it back, distinct from `delete` (which only deactivates the Repull record).
- **Reservation stay terms.** `Reservation` gains `checkInTime`/`checkOutTime`; `ReservationWebhookObject` gains `cancellationPolicy`, `checkInTime`, `checkOutTime`, `status`.
- **New error codes**: `listing_not_api_connected` (403 — `ErrorError` gains `listingId`, `airbnbListingId`, `syncCategory` for this code), `airbnb_rejected`, `connection_reauth_required`, `airbnb_rate_limited`.

### Changed
- `ListingContentUpdateRequest` / `ListingContentUpdateRequestPolicies` expanded for the new cancellation-policy/non-refundable fields; new `ListingContentUpdateRequestDetails` (property type, room type, quiet hours, check-in method).
- `ListingContent`, `ListingContentUpdateResponse`, `ListingPublishResponse` reshaped alongside the new `PublishSectionError` / `ListingPublishAirbnbResponse` typed publish-result models.

### Breaking
- **Model renamed**: `CreateAirbnbAlterationRequest` → `AirbnbAlterationCreateRequest`. The live spec moved this request body from an inline anonymous schema to a named component (`#/components/schemas/AirbnbAlterationCreateRequest`), so the generator picked a new class name. Used as the parameter type on `AirbnbApi::createAirbnbAlteration()` / `createAirbnbAlterationAsync()` / `createAirbnbAlterationAsyncWithHttpInfo()` / `createAirbnbAlterationWithHttpInfo()` / `createAirbnbAlterationRequest()`. Update any `use Repull\Model\CreateAirbnbAlterationRequest;` to `use Repull\Model\AirbnbAlterationCreateRequest;` — field shape is unchanged.

### Notes
- Regenerated with `php-nextgen`; `scripts/relax-enums.php` re-applied (99 files).

## [0.2.15] - 2026-09-15

### Added
Regenerated against the live spec (174 → 175 operations):
- **Bulk listing status.** `ListingsApi::setListingsStatus` (`POST /v1/listings/status`) — activate or deactivate up to 500 listings in one all-or-nothing call. New models `ListingStatusBatchRequest` (`listingIds`, `active`) and `ListingStatusBatchResponse` (`active`, `updated`, `unchanged`).
- **Disconnect one account.** `ConnectApi::deleteConnection($provider, $account_id)` gains the optional `accountId` query param (required when a workspace has more than one account for the provider) and a typed `DeleteConnection200Response` (`disconnected`, `provider`, `accountId`, `listingsDeactivated`). The account's listings are deactivated, not deleted.
- **`ConnectStatus::$accounts`** (`ConnectStatusAccountsInner[]`) on `GET /v1/connect/{provider}` — every Airbnb account the workspace has connected.
- **`403 listing_inactive`** error response, declared on 83 operations.
- Airbnb calendar operations gain `busySubtype`; `AirbnbPricingWriteRequest` LOS `records` are now typed (`AirbnbPricingWriteRequestRecordsInner`).

### Changed
- Lists default to active listings: `GET /v1/listings` accepts `status=active|inactive|archived|all`, `GET /v1/properties` accepts `status=active|inactive|all`. Inactive rows carry identity fields only; reading or writing an inactive listing returns `403 listing_inactive`.
- Airbnb calendar writes (`PUT .../pricing`, `PUT .../availability`) validate more strictly (unknown fields such as `price` are refused with `422 invalid_params`) and declare new errors: `422 airbnb_rejected`, `403 connection_reauth_required`, `429 airbnb_rate_limited`.
- Sending `accessType` to `POST /v1/connect/airbnb` now locks the consent screen to that tier; omit it to let the host choose.

### Deprecated
- Booking.com webhooks endpoints (`GET`/`POST`/`DELETE /v1/channels/booking/webhooks`) are deprecated and always return `403`.

### Notes
- Regenerated with `php-nextgen`; `scripts/relax-enums.php` re-applied (80 files).

## [0.2.14] - 2026-09-11

### Fixed
Regenerated against the live spec after 19 schema corrections were merged upstream. Path/operation inventory is unchanged (124 paths / 174 operations) — only the SHAPES of existing types changed:
- **10 fields renamed snake_case → camelCase** on the wire: `data_freshness` → `dataFreshness` (`AirbnbListingListResponse` and the inline `AirbnbDataFreshness`-bearing responses), `last_synced_at` → `lastSyncedAt`, `fix_url` → `fixUrl` (both on `AirbnbDataFreshness`), `next_cursor` → `nextCursor`, `has_more` → `hasMore` (`Pagination` and cursor-paginated list responses), `monthly_requests` → `monthlyRequests`, `daily_ai_requests` → `dailyAiRequests`, `daily_ai` → `dailyAi`, `dynamic_pricing_listings` → `dynamicPricingListings`, `resets_at` → `resetsAt` (usage/limits responses).
- **3 list responses became bare arrays** instead of `{data, pagination}` wrapper objects: `BookingComApi::listBookingProperties()` now returns `Repull\Model\BookingProperty[]`, `BookingComApi::listBookingConversations()` now returns `Repull\Model\BookingConversation[]`, `VRBOApi::listVrboListings()` now returns `Repull\Model\VrboListing[]`. The `BookingPropertyListResponse`, `BookingConversationListResponse`, and `VrboListingListResponse` wrapper model classes are removed — nothing else referenced them.
- **4 id fields `integer` → `string`**: `AirbnbAlteration::$id`, `AirbnbAlteration::$reservationId`, `AirbnbConnection::$id`, `AirbnbListing::$listingId`.
- **`Property::$latitude` / `Property::$longitude`: `float` → `string`** (decimal degrees, as a string, to avoid float-precision drift).

### Notes
- Regenerated from `https://api.repull.dev/openapi.json`. Generator: `@openapitools/openapi-generator-cli` with `php-nextgen` template.
- `scripts/check-spec-freshness.py` was strengthened to diff full schema shapes (property names, types, required lists), not just the operation inventory — it would have caught this class of drift immediately instead of silently shipping wrong types.
- No hand-maintained files were lost by the `rm -rf src` regen step; the only files that disappeared are the three wrapper model classes above, which no longer exist because their endpoints now return bare arrays.

## [0.2.13] - 2026-09-11

### Added
Regenerated against the live spec (174 operations, 124 paths — path count unchanged, four new METHODS added to existing paths):
- **Guests.** `GuestsApi::createGuest` (`POST /v1/guests`).
- **Reservations.** `ReservationsApi::createReservation` (`POST /v1/reservations`), `ReservationsApi::updateReservation` (`PATCH /v1/reservations/{id}`).
- **Conversations.** `ConversationsApi::sendConversationMessage` (`POST /v1/conversations/{id}/messages`).

### Notes
- Regenerated from `https://api.repull.dev/openapi.json`. Generator: `@openapitools/openapi-generator-cli` with `php-nextgen` template.
- The spec-freshness guard (`scripts/check-spec-freshness.py`) now compares full operations (method + path), not just path keys — these four endpoints were added as new methods on paths that already existed, so a path-only diff would have missed them entirely.

## [0.2.12] - 2026-09-11

### Removed
- **Sandbox API deleted.** `SandboxApi` (`POST /v1/sandbox/reset`, `POST /v1/sandbox/seed`) and its models (`SandboxFixtureRef`, `SandboxResetResult`, `SandboxResetResultDeleted`, `SandboxSeedResult`) are gone — the sandbox was removed from the live API and `sk_test_...` keys now return `401`. README/examples updated to use `sk_live_...`.

### Added
Regenerated against the live spec (89 → 102 → 124 tracked paths over prior drift); this release brings 24 previously-undeclared operations into the SDK:
- **Reviews.** `ReviewsApi::replyToReview` (`POST /v1/reviews/{id}/reply`).
- **Airbnb alterations.** `AirbnbApi::acceptAirbnbAlteration` / `declineAirbnbAlteration` (`POST /v1/channels/airbnb/alterations/{id}/accept` / `/decline`).
- **Booking.com rooms.** `BookingComApi` gains the rooms listing for a Booking.com property (`GET /v1/channels/booking/properties/{id}/rooms`).
- **Booking.com hosted Connect callback.** `ConnectApi::bookingConnectCallback` (`GET /v1/connect/booking/callback`).
- **PMS credential submission.** `ConnectApi::submit{Beds24,Bookingsync,Guesty,Hospitable,Hostaway,Igms,Lodgify,Ownerrez,Smoobu,Vrbo}Credentials` — direct API-key/credential connect flows for ten PMS providers that previously only supported OAuth.
- **Health checks.** `SystemApi` gains `getAtlasHealth`, `getAuthHealth`, `getMcpHealth`, `getWebhooksHealth`, and `getChannelHealth(channel)`.
- **Listing photos.** `ListingsApi::listListingPhotos` / `getListingPhotosUploadUrl` (`GET /v1/listings/{id}/photos`, `POST /v1/listings/{id}/photos/upload-url`).
- **Batch availability.** `AvailabilityApi::batchAvailability` (`POST /v1/availability/batch`).
- **Quotes.** New `POST /v1/quotes` endpoint (pricing quote for a stay).

### Notes
- Regenerated from `https://api.repull.dev/openapi.json`. Generator: `@openapitools/openapi-generator-cli` with `php-nextgen` template.
- `POST /v1/reviews/{id}/reply` was missing its `{id}` path-parameter declaration in the live spec, which fails openapi-generator's spec validation and — if validation is skipped — silently drops `id` from the generated method signature (`ReviewsApi::replyToReview` would have built requests against the literal, unsubstituted `/v1/reviews/{id}/reply` URL). A fix for the spec source (`repull-api`) has been prepared and committed locally on that repo's `fix/reviews-reply-path-param` branch (not yet merged/deployed). This SDK was generated against a locally-patched copy of the spec carrying that same parameter declaration (`id: integer, in: path, required`) so `replyToReview(int $id, ...)` works correctly today; the *committed* `openapi/v1.json` in this repo is untouched and remains byte-for-byte identical to the live spec.
- Examples (`examples/quickstart.php`, `examples/connect_airbnb.php`) updated for current method names (`listReservations`, `createConnection`, `getConnectStatus`) — they referenced pre-rename method names (`v1ReservationsGet`, `v1ConnectProviderPost`, `v1ConnectProviderGet`) that no longer exist in the generated client.

## [0.2.9] - 2026-07-26

### Added
- **Deactivate a listing.** `ListingsApi::deactivateListing` (`DELETE /v1/listings/{id}`) unpublishes/deactivates a listing.
- **Reactivate / toggle a listing.** `ListingsApi::updateListingActive` (`PATCH /v1/listings/{id}`) updates a listing's active state.

### Notes
- `POST /v1/listings` now documents a `402` response (billing/quota required) in addition to `201`/`400`.
- Regenerated from `https://api.repull.dev/openapi.json`. Generator: `@openapitools/openapi-generator-cli` with `php-nextgen` template.

## [0.2.7] - 2026-06-25

### Added
- **Booking.com hosted Connect flow.** New methods on `ConnectApi` for connecting a Booking.com hotel: `verifyBookingHotel` (`POST /v1/connect/booking/verify`), `listConnectBookingRooms` (`GET /v1/connect/booking/rooms`), and `mapConnectBookingRooms` (`POST /v1/connect/booking/map-rooms`), plus `createConnectSession` (`POST /v1/connect`) for the multi-channel Connect picker session. `CreateConnectionRequest::$redirect_url` now applies to Airbnb + Booking.com hosted connect flows (previously Airbnb only).
- **`channel` filter on `GET /v1/properties`.** `PropertiesApi::listProperties` accepts an optional `channel` argument to filter to properties with an active link on the given OTA/channel (`airbnb`, `booking`, `vrbo`). Omit to include every channel.
- **`channels` array on `Property`.** Each property now returns `channels` — the OTAs/channels it is actively published on (e.g. `airbnb`, `booking`, `vrbo`). Empty array when the property has no active channel links. Accessor: `Property::getChannels()`.

### Notes
- Regenerated from `https://api.repull.dev/openapi.json`. Generator: `@openapitools/openapi-generator-cli` with `php-nextgen` template.
- Enum validators relaxed in 58 model files for forward compatibility; const-name `/`→`_` fix applied by `scripts/relax-enums.php`.

## [0.2.6] - 2026-06-24

### Fixed
- **Valid PHP constant names for webhook event types.** The `php-nextgen` generator turned dotted enum values (`account.created`, `ai.operation.completed`, `reservation.message.received`, …) into constant names with an illegal `/` separator (`WebhookEvent::TYPE_ACCOUNT/CREATED`), producing a `Syntax error, unexpected '/'` that failed `phpstan` and made `src/Model/WebhookEvent.php` un-parseable. The post-codegen patcher (`scripts/relax-enums.php`) now rewrites `/` to `_` in generated const declarations and `self::` references, yielding valid names (`WebhookEvent::TYPE_ACCOUNT_CREATED`, `TYPE_AI_OPERATION_COMPLETED`, `TYPE_RESERVATION_MESSAGE_RECEIVED`, …). Reproduced on generator 7.22.0 and 7.23.0, so the fix is version-independent.

### Notes
- Includes the `messaging` Airbnb Connect access scope from 0.2.5 (`CreateConnectionRequest::ACCESS_TYPE_MESSAGING`).
- Regenerated from `https://api.repull.dev/openapi.json`. Generator: `@openapitools/openapi-generator-cli` with `php-nextgen` template.

## [0.2.5] - 2026-06-24

### Added
- **`messaging` Airbnb Connect access scope (read + send guest messages, no property management).** `POST /v1/connect/airbnb` now accepts `accessType: "messaging"` alongside `read_only` and `full_access`. The `messaging` scope grants read scopes plus message read/send but NOT property management, so it can coexist with another app (e.g. an existing PMS) that already holds property management on the same Airbnb account. Exposed as `CreateConnectionRequest::ACCESS_TYPE_MESSAGING`.

### Notes
- Regenerated from `https://api.repull.dev/openapi.json`. Generator: `@openapitools/openapi-generator-cli` with `php-nextgen` template.
- Enum validators relaxed in 58 model files for forward compatibility.

## [0.2.4] - 2026-05-15

### Added
- **`listings_limit_exceeded` (402) error documentation across every generated model.** The API now returns `402 Payment Required` with `error.code = "listings_limit_exceeded"` when a customer is over their tier's active-listing cap (free=5, starter=50, custom=unlimited). Unlike 429, this is NOT a "wait and retry" condition — `Retry-After` is not set. Recovery: `DELETE` listings to fall under the cap, or upgrade at `repull.dev/dashboard/billing`. `/v1/health`, `/v1/usage/*`, and any `DELETE` are exempt. The 402 envelope mirrors `rate_limit_exceeded` and adds `tier`, `limit`, `active_listings`, `upgrade_url`. Tracks repull-api PR #66.

### Notes
- Regenerated from `https://api.repull.dev/openapi.json`. Generator: `@openapitools/openapi-generator-cli` with `php-nextgen` template.
- Pre-existing PHPStan warnings on `WebhookEvent::TYPE_*` constants are not introduced by this regen (present on prior tagged releases).

## [0.2.2] - 2026-05-07

### Added
- **`?include=amenities` query param** on `GET /v1/listings/{id}` and `GET /v1/properties/{id}` — opt-in expansion that returns the listing/property with its amenities array hydrated. Pass `include=amenities` to receive the expanded payload; omit to keep the lean default response. Unknown values return 422.
- New `ListingAmenity` model and amenity arrays on `Listing` / `Property` responses.

### Notes
- Regenerated from `https://api.repull.dev/openapi.json`. Tracks repull-api PRs #59 and #61.
- Generator: `@openapitools/openapi-generator-cli` with `php-nextgen` template.
- Enum validators relaxed in 58 model files for forward compatibility.
- `vendor/bin/phpunit` (4 tests) green.

## [0.2.1] - 2026-05-06

### Changed
- Reservation `primaryGuest` / `occupancy` / `financials` shape regen.

## [0.2.0] - 2026-05-02

### Breaking
- **Canonical pagination envelope.** Every paginated list response is now `{ data: [...], pagination: { nextCursor, hasMore, total? } }`. The bespoke `CursorPagination`, `ReservationPagination`, `MarketBrowsePagination`, and `WebhookDeliveryListResponsePagination` classes are removed; one shared `Pagination` model is used everywhere.
- **All field names are camelCase.** Underscored attribute names on the wire (e.g. `external_id`, `listing_id`, `nightly_rate`, `submitted_at`) are now `externalId`, `listingId`, `nightlyRate`, `submittedAt`. PHP property names on the generated models still use snake_case internally, but the JSON-encoded payload — and the OpenAPI attribute map — is camelCase across every model.
- **All IDs are string-typed.** `Reservation.id`, `Review.id`, `Listing.id`, `Guest.id`, `Conversation.id`, etc. switch from `int` to `string`. Update consumer call sites that compared IDs as integers (`if ($r->getId() === 123)` → `if ($r->getId() === '123'`).
- **`POST /v1/connect/{provider}` (Airbnb)** — the response field renamed `oauthUrl` → `url` to match the multi-channel `ConnectSession` shape. `ConnectSession.url` is now the single canonical field for any hosted Connect URL the SDK returns.
- **`GET /v1/markets`** — response renamed `markets` → `data`, `total_in_filter` → `total` (now nested under `pagination`). Use `$response->getData()` and `$response->getPagination()->getTotal()`.
- **`GET /v1/reviews/{id}`** — returns the bare `Review` object, no `{ review: ... }` wrapper. The `ReviewGetResponse` model is removed; deserialize directly into `Review`.
- **`GET /v1/channels/airbnb/{listings,reservations,messaging,reviews}`** — all wrapped in `{ data, pagination }` envelopes (`AirbnbListingListResponse`, `AirbnbReservationListResponse`, `AirbnbThreadListResponse`, `AirbnbReviewListResponse`). Iterate via `$resp->getData()` and paginate via `$resp->getPagination()->getNextCursor()`.

### Added
- **Self-documenting error envelope.** `Error.error` now exposes `code`, `message`, `fix` (recovery steps), `docsUrl`, `requestId`, `field`, `valueReceived`, `validValues`, `didYouMean`, `retryAfter`, plus `support` (links to docs/status/contact). Designed for AI agents and SDK consumers to self-recover without escalating.
- **Rate-limit headers** documented in the API description: `X-RateLimit-Limit`, `X-RateLimit-Remaining`, `X-RateLimit-Reset`, `X-RateLimit-Policy`, `Retry-After`. SDK callers should honor `Retry-After` on 429 with exponential backoff + jitter.
- **`X-Request-ID` header** echoed on every response and embedded in error envelopes as `requestId`.
- **`X-Schema` header** on all 10 read endpoints — pass a custom schema slug to receive responses remapped to your field names.
- **Custom Schemas API** (`SchemaApi`) — 5 CRUD operations: create / list / get / update / delete custom field-mapping schemas.
- **Detail endpoints** added for one-off fetches: `GET /v1/conversations/{id}`, `GET /v1/listings/{id}`, etc., wired into the canonical envelope.
- **Key prefix support** — `sk_test_` (sandbox) and `sk_live_` (production) prefixes are documented as the canonical auth scheme.

### Notes
- Regenerated from `https://api.repull.dev/api/repull/openapi.json` (info.version `1.0.0`).
- Generator: `@openapitools/openapi-generator-cli` with `php-nextgen` template.
- Enum validators relaxed in 33 model files for forward compatibility.
- `composer validate --strict` clean. `vendor/bin/phpunit` (4 tests) green. `vendor/bin/phpstan analyse` (level configured in `phpstan.neon`) clean.

## [0.1.2] - 2026-05-02

### Added
- **Custom Schemas API** (`SchemaApi`) — 5 CRUD operations for managing custom field-mapping schemas:
  - `POST /v1/schema/custom` — create a schema
  - `GET /v1/schema/custom` — list schemas
  - `GET /v1/schema/custom/{id}` — fetch one
  - `PATCH /v1/schema/custom/{id}` — update
  - `DELETE /v1/schema/custom/{id}` — delete
- New `CustomSchema*` model classes: `CustomSchema`, `CustomSchemaCreate`, `CustomSchemaCreateResponse`, `CustomSchemaListResponse`, `CustomSchemaSummary`, `CustomSchemaUpdate`, `CustomSchemaDeleteResponse`, plus `CustomSchemaMappings` typing.
- Optional `X-Schema` header parameter on all read endpoints (10 GETs across reservations, listings, guests, conversations, reviews) — pass a custom schema slug to receive responses remapped to your field names.

### Changed
- **Breaking — Reservation shape**: matches the corrected upstream contract.
  - `propertyId` → `listingId`
  - `guestFirstName` / `guestFirst*` fields → `guestId` + `guestName` + structured `guestDetails`
  - Existing call sites that read `$reservation->getPropertyId()` or `$reservation->getGuestFirstName()` must be updated to `getListingId()` / `getGuestName()` / `getGuestDetails()`.

### Notes
- Regenerated from `https://api.repull.dev/openapi.json` (info.version `1.0.0`).
- Generator: `@openapitools/openapi-generator-cli` with `php-nextgen` template.
- Enum validators relaxed for forward compatibility (31 model files patched).

## [0.1.1] - 2026-05-01

### Added
- Conversations, Guests, and Reviews resources.
- Cursor-paginated reservations endpoint.

## [0.1.0] - 2026-05-01

- Initial release of the Repull PHP SDK (PHP 8.1+, php-nextgen template).
