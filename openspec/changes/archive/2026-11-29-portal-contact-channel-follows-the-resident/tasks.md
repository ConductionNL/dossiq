# Tasks: portal-contact-channel-follows-the-resident

Tier: V1. Kind: code. Half: portaliq `identity-profile-page`.

## 1. The property

- [x] 1.1 (Ruben 10 Oct, decision 171, Q-dossiq-L2-3 option 2, against the recommendation: the slug enum AND the ZGW mapping. Built: `case.communicationChannel` is a string with the enum email, portal, post, website, zgw-api in `dossiq_register.json` (case 1.41.0), next to `communicationChannelSource`, the value it arrived as. `lib/Service/CommunicationChannel.php` maps a ZGW URL to the slug an administrator mapped it to (`zgw_communication_channel_map`), else `zgw-api`, and intake words to their slug; `ZgwService::applyInboundMapping()/applyOutboundMapping()` run it for a zaak, so no ZGW-created case is refused and the zaak answers with the URL it was given; `ChannelIntake` normalises a message's channel. `lib/Repair/NormaliseCommunicationChannelValues.php` (registered post-migration after InitializeSettings) converts stored values first-run and keeps what it replaced; it replaces the never-registered `ReportCommunicationChannelValues`. Tests: `CommunicationChannelTest`, `ZgwCommunicationChannelBoundaryTest`, `ChannelIntakeCommunicationChannelTest`, `NormaliseCommunicationChannelValuesTest`.) Re-declare `case.communicationChannel` as a slug enum, and a repair step for the stored values outside it (design D3).
  - unit: a schema test asserts the enum; the repair step converts every value off the slugs and keeps what it held

## 2. The listener

- [x] 2.1 (`lib/Listener/PortalContactDetailsChangedListener.php`, registered by name in `CrossAppListenerRegistrar`; `PortalContactDetailsChangedListenerTest`, `CrossAppListenerRegistrarTest::testTheContactChannelFactIsBound`) `PortalContactDetailsChangedListener` and its guarded registration in `CrossAppListenerRegistrar` (design D1, D2).
  - unit: with a stub event class, running cases of the subject get the mapped channel and a timeline entry, ended cases do not, `phone` leaves the channel and adds the entry, and a failing write is logged, not thrown

## 3. Live check

- [x] 3.1 (live pass, decision 139; `git grep "new PortalContactDetailsChangedEvent"` in portaliq origin/development finds the emitter in `PortalContactAddressService.php`, 10 Oct) Before closing: `git grep "new PortalContactDetailsChangedEvent"` in portaliq finds the emitter; then a resident sets "By post" in the portal and the acknowledgement of their running case goes by post.
  - 28 Nov (own NC 34 + MariaDB, OpenRegister main, portaliq and dossiq development): the emitter is at
    `PortalContactAddressService.php:216`. "By post" reached no running case, because portaliq names the
    organisation by slug and a case carries its uuid. Fixed in #7074, after which both running cases take
    `post` and the ended case is left alone. The acknowledgement still went by `portal-inbox`:
    `RequesterNoticeSender` has no paper-post transport and does not read the case's channel. That is queued
    as a product question for Ruben. Tick this task once it is decided and built.
  - 29 Nov (help-dossiq-2): decided 28 Nov (FINISH-ORDER DECISIONS, 'By post' contact channel, option a) and
    built: `lib/Service/Notification/PaperPostChannel.php` renders the notice as a letter PDF through Filinq,
    files it on the case and writes a "Print and post: <subject>" task for the case's handler and team;
    `RequesterNoticeSender` tries it first when `communicationChannel` is `post` and falls through on a
    refusal (REQ-PORTAL-025). Tests: `PaperPostChannelTest`, `RequesterNoticeSenderPaperPostTest`.

## 4. Validation

- [x] 4.1 `openspec validate portal-contact-channel-follows-the-resident --strict`, `npm run lint`, `composer check:strict` once before push.
  - 29 Nov (help-dossiq-2, #7189): `composer check:strict` once (failures the same set as on development, none in
    touched code), `npm run lint` (2 errors, both on development), hydra diff check clean on touched lines. The
    openspec CLI is not installed in the cloud sandbox; the delta was checked by hand on archive: REQ-PORTAL-017
    and -018 were already taken in `openspec/specs/portal-contribution/spec.md`, so the slug requirement is
    synced as REQ-PORTAL-024 and the post requirement as REQ-PORTAL-025.
