# PETHEAL ANDROID — FORENSIC TECHNICAL AUDIT

**Application:** PetHeal Android (`com.christopheraldoo.petheal`)
**Version audited:** versionName 1.1.0 / versionCode 2 — source tree `PetHeal_Android/`
**Audit date:** 2026-12-13
**Auditor role:** Principal Android Engineer + Mobile Security Auditor + QA + Strict Final-Project Examiner
**Audit type:** Full read-only source audit + live build/test execution + on-device verification

---

## Audit method and evidence base

| Activity | Command / tool | Result |
|---|---|---|
| Source inventory | `find app/src -name "*.kt"`, `wc -l` | 217 Kotlin files, **68,932 lines** in `app/src/main` |
| Build verification | `./gradlew assembleDebug --offline` | **BUILD SUCCESSFUL** (5m 46s) |
| Unit tests | `./gradlew testDebugUnitTest --offline` | **141 tests, 1 skipped, 0 failures** (verified this run) |
| Static analysis | `./gradlew lintDebug --offline` | **BUILD FAILED — 1 error, 100 warnings** |
| On-device UI | `adb` (Infinix X6855, Android 16 / SDK 36, 1080×2436, 440dpi), `uiautomator dump`, `screencap` | Screens rendered, measured, and inspected at 100% and 130% font scale, portrait and landscape |
| Runtime state | `adb shell run-as …`, live `logcat` | App-private storage and SharedPreferences inspected (values redacted); **no crash/ANR in session log** |
| Backend cross-check (read-only) | `PetHeal_Backend/app/Http/Controllers/Api/*.php` | Confirmed server-side enforcement of price, clinic and ownership |

**Not performed (and therefore not claimed):** real payment execution, account deletion, booking creation on production data, certificate attacks, fuzzing, root/emulator tampering, multi-device concurrency tests. Anything below that depends on those is marked **Needs runtime verification**.

---

# A. EXECUTIVE SUMMARY

## A.1 Overall condition

PetHeal Android is **not a beginner project that happens to compile**. It is a large (≈69k LOC), feature-dense, multi-tenant healthcare-adjacent app with Hilt DI, a Retrofit/OkHttp stack with per-account HTTP caching, an offline snapshot cache, Firebase messaging, in-app Midtrans payment, PDF/receipt generation, caregiver sharing, service requests, and biometric gating. Nineteen distinct unit-test classes exist and the app builds and runs cleanly on a physical Android 16 device.

It is, however, **not production-ready**. The gap is not "missing features". The gap is **control failure**: the project contains the *correct mechanisms* but applies them **inconsistently**, so the security and design guarantees it advertises are only partly true. The single most damaging pattern found in this audit is:

> A protection was implemented in one path (login, list screen, logout button, design tokens, encryption layer) and quietly **not** applied in the parallel path (session-expiry, deep link, reboot, screen-level hardcoded values, snapshot mirror). The result looks protected and is not.

## A.2 Most serious findings (top 10)

| # | Finding | Sev | Status |
|---|---|---|---|
| 1 | Sanctum session token stored **in plaintext** in `SharedPreferences` (`petheal_session_snapshot.xml`), defeating the Keystore AES-GCM encryption used for the same token in DataStore | **High** | **Confirmed on device** |
| 2 | Session **expiry (401)** path clears only the session, **not** the offline cache / medical-record cache / HTTP cache that normal logout clears → previous account's pet & medical data remain readable to the next account on a shared device | **High** | Confirmed in code |
| 3 | "Medical record lock" (biometric) is enforced **only** on the records list screen; record detail, lab results, notification deep links and booking links bypass it | **High** | Confirmed in code |
| 4 | Final "Buat booking" CTA stays **enabled while the request is in flight** and the ViewModel has **no re-entrancy guard** → duplicate booking/payment initiation | **High** | Confirmed in code |
| 5 | Release build config hardcodes Midtrans **sandbox** Snap URL; the Midtrans SDK dependency is declared but never used | **High** | Confirmed in build config |
| 6 | `./gradlew lintDebug` **fails** (JavascriptInterface error) → the project's own quality gate is red; 100 warnings tolerated | **High (process)** | Verified this run |
| 7 | No UI tests, no ViewModel tests, 0 `testTag`, 1 instrumented test file | **High (process)** | Verified in source/test results |
| 8 | Design system exists as tokens but is bypassed at scale: **23 distinct corner radii**, spacing tokens used **once**, ~1,880 raw `fontSize` overrides, **193 texts below 11sp** | **Medium** | Measured |
| 9 | Bottom navigation **truncates at 130% font scale** (measured: "Profil" rendered in a 40px box on a 1080px screen); landscape layout is broken and not locked | **Medium** | **Confirmed on device** |
| 10 | Medication reminders: notification tap **never opens the record**, alarms **do not survive reboot**, inexact alarms are deferred by Doze | **Medium** | Confirmed in code |

## A.3 Architecture, security, UX, performance in one line each

- **Architecture:** clean layering *on paper* (screen → ViewModel → repository → Retrofit), but implemented as **giant screen files** (one Composable file is 4,262 lines) with no feature modularisation; comprehensible today, unmaintainable at 2× size.
- **Security:** strong *infrastructure* (no cleartext, system trust anchors only, `allowBackup=false`, encrypted DataStore token, server-authoritative payments, tenant checks server-side) undermined by **inconsistent application** of those controls (plaintext snapshot, incomplete session teardown, bypassable biometric gate, unrestricted payment WebView navigation).
- **UI/UX:** visually coherent at a glance and clearly better than typical student work, but **token discipline is absent** and the layout is fragile: it breaks at 130% font scale, in landscape, and with long Indonesian strings; a documented "no gradient on cards" rule is violated by a shipped card.
- **Performance:** no blocking main-thread I/O found in the reviewed hot paths (photo compression is correctly off-main), sensible timeouts and GET-only retries; problems are **redundant network on resume**, **stale-image cache policy**, and **non-lazy home screen**.

## A.4 Production readiness

**Verdict: NOT production-ready.** Suitable for a final-project defence or an internal pilot with test accounts; **not** suitable for real patient data or real money without P0/P1 remediation. Blocking classes: token at rest, cross-account data retention after session expiry, bypassable medical-record lock, duplicate-submit on a financial action, red lint gate, and zero UI regression tests.

---

# B. COMPLETE APPLICATION COVERAGE

## B.1 Structural inventory (discovered independently)

| Dimension | Count | Evidence |
|---|---|---|
| Kotlin source files | 217 | `find app/src -name "*.kt"` |
| Lines in `app/src/main` | 68,932 | `wc -l` |
| Navigation destinations | **45** | `grep -c "composable(" ui/navigation/PetHealNavHost.kt` |
| Bottom-nav tabs | 5 (Beranda, Hewan, Booking, Rekam Medis, Profil) | `PetHealBottomNav.kt` |
| Declared API endpoints | 139 | `ApiService.kt` |
| Repositories | 23 | `data/repository/` |
| ViewModels | 37 | class scan |
| Retrofit model files | 7 (`Models`, `PetShopModels`, `ChatModels`, `DiscoveryModels`, `MidtransModels`, `RefundAccountModels`, `DeviceSecurityModels`) | `data/model/` |
| Unit test classes | 20 (141 tests) | `app/build/test-results/` |
| Instrumented test classes | **1** | `app/src/androidTest/` |
| Room / SQLDelight databases | **0** (file-based JSON cache + DataStore instead) | `data/local/OfflineCache.kt` |

## B.2 Screen / destination coverage (all 45)

| # | Route | Screen | Audited |
|---|---|---|---|
| 1 | `splash` | SplashScreen | Source + observed |
| 2 | `onboarding` | OnboardingScreen (+OnboardingArtwork) | Source |
| 3 | `login` | LoginScreen (email/password, Google, captcha, device lock countdown) | Source |
| 4 | `register` | RegisterScreen | Source |
| 5 | `verify-otp/{email}` | OtpVerificationScreen | Source |
| 6 | `complete-setup` | CompleteSetupScreen | Source |
| 7 | `phone-setup` | PhoneSetupScreen | Source |
| 8 | `home` | HomeScreen (dashboard, setup card, quick actions, nearby doctors, promo) | **Source + device** |
| 9 | `clinics/discover` | ClinicDiscoveryScreen (search, 4 filter groups, category rail) | **Source + device** |
| 10 | `clinics/{slug}` | ClinicDetailScreen (services, reviews, active-clinic warning) | Source |
| 11 | `compare?…` | PriceCompareScreen | Source |
| 12 | `pet-shop` | PetShopScreen | Source |
| 13 | `pet-shop/product/{id}` | PetShopProductScreen | Source |
| 14 | `pet-shop/checkout` | PetShopCheckoutScreen | Source |
| 15 | `pet-shop/orders` | PetShopOrdersScreen | Source |
| 16 | `pet-shop/orders/{id}` | PetShopOrderDetailScreen (+PickupPassCard, in-app WebView) | Source |
| 17 | `pet-shop/orders/{id}/receipt` | PetShopReceiptScreen | Source |
| 18 | `pets` | PetsScreen (list, weight chart, vaccinations, add/edit forms) | **Source + device** |
| 19 | `pets/add` | AddPetScreen | Source |
| 20 | `pets/edit/{id}` | EditPetScreen | Source |
| 21 | `pets/{id}` | PetDetailScreen | Source |
| 22 | `pets/{id}/caregivers` | PetCaregiversScreen | Source |
| 23 | `caregivers` | CaregiverHubScreen | Source |
| 24 | `doctors` | DoctorsScreen | Source |
| 25 | `doctors/{id}?autoReview&clinicId` | DoctorDetailScreen | Source |
| 26 | `bookings` | BookingsScreen (2 tabs, filter sheet, invoice center, refund proof) | **Source + device** |
| 27 | `bookings/start?…` | BookingStartScreen | Source |
| 28 | `bookings/create/{doctorId}/{petId}?…` | CreateBookingScreen (inside BookingsScreen.kt) | Source |
| 29 | `bookings/{id}` | BookingDetailScreen (inside BookingsScreen.kt) | Source |
| 30 | `chats` | ChatListScreen | Source |
| 31 | `chats/{id}?…` | ChatConversationScreen (long-poll + TTS) | Source |
| 32 | `lab-results` | LabResultsScreen | Source |
| 33 | `medical-records` | MedicalRecordsScreen (biometric gate) | Source |
| 34 | `medical-records/{id}` | MedicalRecordDetailScreen | Source |
| 35 | `service-requests?…` | ServiceRequestsScreen (form, offer accept/reject) | Source |
| 36 | `profile` | ProfileScreen (delete account, OTP flows, refund sheet) | **Source + device** |
| 37 | `profile/edit` | EditProfileScreen | Source |
| 38 | `notifications` | NotificationsScreen | Source |
| 39 | `privacy-security` | PrivacySecurityScreen | Source |
| 40 | `devices-security` | DevicesSecurityScreen | Source |
| 41 | `help-support` | HelpSupportScreen | Source |
| 42 | `about` | AboutScreen | Source |
| 43 | `payment-medical/{bookingId}/{recordId}/{amount}` | MedicalExtraPayment (PaymentScreen reuse) | Source |
| 44 | `payment/{bookingId}/{isDp}/{totalAmount}/{isRemaining}?methods` | PaymentScreen + Midtrans WebView | Source |
| 45 | `payment-result/…` | PaymentResultScreen | Source |

## B.3 Non-route UI surfaces (dialogs, sheets, overlays, components)

Discovered and reviewed: `ResetPasswordSheet`, `ClinicPickerSheet`, `ClinicHelpSheet`, `BookingFilterBottomSheet`, `InvoicePaymentMethodSheet`, `InvoiceCenter`, `PaymentReceiptSheet`, `PaymentReceiptImage`, `RefundProofCard`, `RefundAccountSheet`, `PayAtClinicNoticeCard`, `BookingShareCard`, `BookingSlotPicker`, `TurnstileBox`, `CaptchaField`, `OtpInput`, `PasswordStrengthMeter`, `WeightTrendChart`, `SkeletonLoading`, `StatusBadge`, `EmptyState`, `ErrorState`, `InlineErrorBanner`, `OfflineCacheBanner`, `ClinicDiscoveryCard`, `ClinicContactActions`, `PetHealBottomNav`, delete-account 3-step dialog (typing `HAPUS` + OTP), pay-at-clinic notice, queue-announcement TTS channel, medication reminder notification.

## B.4 Background / platform surfaces

FCM service (`PetHealFirebaseService`), medication alarms (`MedicationReminderScheduler` + `MedicationReminderReceiver`), TTS queue announcement (`QueueAnnouncementPlayer`, `QueueAnnouncementLedger`), `FileProvider` (camera temp files, share cards, receipts), MediaStore writes (receipt PNG/PDF, medical record PDF), deep links `petheal://open/…`, notification-tap routing in `MainActivity`, `AppVisibilityTracker`.

## B.5 Permissions declared and reasoned

`INTERNET`, `ACCESS_NETWORK_STATE`, `POST_NOTIFICATIONS`, `ACCESS_COARSE/FINE_LOCATION` (+ optional hardware features), `CAMERA` (optional), `READ_EXTERNAL_STORAGE` (≤32), `WRITE_EXTERNAL_STORAGE` (≤28), `READ_MEDIA_IMAGES`, `ACCESS_WIFI_STATE`, plus `<queries>` for TTS. **No `RECEIVE_BOOT_COMPLETED`** — see FUN-03. Permission set is broadly proportionate; `READ_MEDIA_IMAGES` is used only for photo picking and should be replaced by the Photo Picker.

## B.6 Explicitly *not* verified

1. Any flow requiring a live payment (Snap sandbox transaction, webhook settlement, refund disbursement).
2. Delete-account end-to-end (deliberately not executed — destructive).
3. Multi-device concurrency on the same account (device list revocation race).
4. Real TalkBack session (accessibility was assessed by code + measured layout, not by a screen-reader walkthrough).
5. Backend web portals (`AUDIT_WEB_*` documents exist but are out of scope here).
6. Performance profiling with Macrobenchmark/Perfetto — no benchmark harness exists in the repo, so no FPS/startup numbers are claimed.
7. iOS/web parity, push delivery latency, ngrok-tunnel failure modes under real traffic.

---

# C. DETAILED UI/UX FINDINGS

The visual language is recognisably PetHeal: green brand header, white rounded cards, soft chip badges, floating bottom pill. It reads as *intentional*, not as a random template dump. The problems below are about **discipline under stress** — different data lengths, different font scales, different orientations, different screens implementing the "same" component differently.

### C.1 Finding table

| ID | Screen / component | Problem | Why it matters | Sev | Verified |
|---|---|---|---|---|---|
| UX-01 | `PetHealBottomNav` | At font scale 130% the "Profil" label is truncated to a 40px-wide ellipsis and tab labels lose all gutter spacing | 5-tab nav becomes unreadable for the exact users who enlarged text | **High** | On device + `uiautomator` bounds |
| UX-02 | Whole app | Landscape is broken: the green header consumes ~45% of the height and the floating nav overlaps card content; no orientation strategy | Rotation is a normal user action; tablets/foldables get a broken product | **Medium** | On device |
| UX-03 | All screens | Design tokens are *declared* but not *used*: 23 distinct corner radii, `PetHealSpacing` referenced once, ~1,880 raw `fontSize` overrides | No single source of truth ⇒ drift is guaranteed with every new screen | **Medium** | Measured (below) |
| UX-04 | All screens | 338 hard-coded Indonesian `Text("…")` vs 264 `stringResource`, single locale folder | Copy changes and localisation require code edits; mixed convention confuses contributors | **Medium** | Measured |
| UX-05 | Error/empty states | Only 12/35 screen files use the shared `ErrorState`; 10/35 use `EmptyState`; the rest hand-roll variants | Five different "something failed" screens in one app | **Medium** | `grep` census |
| UX-06 | `ClinicDiscoveryScreen` category rail | Fixed `width(78.dp)` tiles break "Laboratorium" mid-word (`Laboratoriu / m`) at 10.5sp | Visible broken text on a primary discovery surface | **Low-Med** | On device + `ClinicDiscoveryScreen.kt:456` |
| UX-07 | `PayAtClinicNoticeCard` | Dark emerald gradient card + two decorative offset circles + 18dp shadow + 22dp radius, violating the project's own documented rule "no gradients on cards" | Exactly the "AI-generated card" look the project says it avoids; hard-coded hex palette | **Low** | `PayAtClinicNoticeCard.kt:51-60, 96` vs `Brand.kt` doc |
| UX-08 | Profile vs. quick actions | Green-on-green icon tiles in quick actions, grey-on-grey icon tiles in settings, same screen | Two competing icon systems on one surface | **Low** | On device |
| UX-09 | Theme | `DarkColorScheme` exists and `values-night/` exists, but `PetHealTheme(darkTheme = false)` is the only call site | Users in system dark mode get a fully white app; the dark code is dead | **Low-Med** | `Theme.kt:55`, `grep PetHealTheme(` |
| UX-10 | 138 call sites | `maxLines = 1` + ellipsis on Indonesian copy; measured truncations: header subtitle "Profil dan riwayat kesehat…", profile email "christopher.aldo1@sm…", profile "Sejak …" | Information is silently lost, not merely shortened | **Low** | On device |
| UX-11 | Forms / global | 0 `heading()` semantics, 0 `testTag`, only 4 `semantics { }` blocks app-wide; 250 `contentDescription = null` | Screen-reader navigation has no landmarks; no stable hook for UI tests | **Medium** | `grep` census |
| UX-12 | `OtpInput` | Six `BasicTextField`s with no per-field semantics ("digit 1 of 6"), no error announcement | Blind users cannot tell which digit box has focus | **Low-Med** | `OtpInput.kt` |
| UX-13 | Deep-link error state | A 404 booking renders a bare message + "Coba Lagi" + a duplicate snackbar with the same sentence; no app bar, no screen title | User has no context of where they are; retry cannot succeed for a 404 | **Low** | On device |
| UX-14 | Pets empty state | Two competing primary CTAs for the same action ("Tambah Hewan Pertama" button + "Tambah Hewan Baru" banner) | Duplicate decision point in an empty state | **Low** | On device |
| UX-15 | Home / Profile | The same fact repeated as badge and as table row ("Pemilik hewan" twice on Profile) | Visual noise; suggests no content audit | **Low** | On device |
| UX-16 | Home | Content renders under the system gesture bar while scrolling (measured "Jadwal terdekat" at y≈2317 on a 2436px screen) | Text becomes half-hidden behind the gesture handle | **Low** | `uiautomator` bounds |

### C.2 Quantitative proof that the design system is not enforced

Measured across `app/src/main/java/.../ui`:

```
RoundedCornerShape(<n>.dp) occurrences, 23 distinct values:
  107× 14dp   99× 12dp   79× 16dp   39× 18dp   34× 20dp   33× 999dp
   33× 22dp   28× 10dp   20× 24dp   13× 13dp   10× 11dp    9× 8dp
    7× 6dp     7× 28dp    6× 15dp    5× 2dp     3× 30dp    2× 90dp
    2× 64dp    2× 4dp     2× 32dp    1× 9dp     1× 7dp
```
The declared token set is `PetHealRadius = {8, 12, 16, 20, 24, 999}` (`DesignTokens.kt`). **18 of the 23 in-use radii are not tokens** — and the most-used value (14dp, 107×) is not a token either.

```
PetHealSpacing references in UI: 1   (DesignTokens.kt itself defines 7 steps)
fontSize overrides: ~1,880 across 20+ distinct sizes
  12sp×274  13sp×197  11sp×197  14sp×102  10sp×78  11.5sp×65  10.5sp×53
  15sp×45   12.5sp×43 13.5sp×26 8sp×21    9.5sp×18 9sp×16    7.5sp×4 …
Texts below Material's 11sp labelSmall floor: 193
```

Every one of those fractional sizes is a manual decision re-made per screen. This is the single strongest signal that "design system" exists in documentation, not in practice.

### C.3 Screen-by-screen notes (observed)

- **Home:** hierarchy is good (greeting → stats → setup card → quick actions → schedule → doctors → promo → activity). Weaknesses: the setup card shows 5 rows where one row ("Data hewan") silently has **no** status label while the other four say "Selesai"; at 130% the progress row gap shrinks to ~30px and would collide at 150%.
- **Pets (empty):** strong empty state, but duplicated CTA (UX-14); header subtitle truncates.
- **Bookings (empty):** filter icon is present in an empty state where there is nothing to filter (dead control), and the segmented tab pill sits inside the header with adequate contrast.
- **Profile:** information architecture is genuinely good (account data → settings → session → version). Failures are truncation (email, join date) and duplication (account type).
- **Clinic discovery:** the most data-dense screen; chip row is horizontally scrollable (correct), but the category rail is fixed-width (UX-06) and the "COMPANY" stamp placeholder art reads as unfilled template.
- **Payment:** WebView with a custom header overlay is a reasonable pattern; the overlay's padding hack `setPadding(0, 120, 0, 0)` (hard-coded px) is density-dependent — on a 440dpi device 120px ≈ 44dp, on a 320dpi device ≈ 60dp, so the Snap page header will be clipped differently per device.

---

# D. FUNCTIONAL AND BUSINESS LOGIC FINDINGS

## D.1 What is genuinely correct (verified, not assumed)

These are stated because an examiner must not invent problems:

1. **Payment amounts are server-authoritative.** `BookingController::store` recomputes `total_amount` from `services.price` and ignores the client value; `PaymentController::createSnapToken` compares the requested `gross_amount` to `booking->total_amount`/`dp_amount` and returns 422 on mismatch. Client-side amount passing (`Payment.route` carries `totalAmount` as a URL Float) is therefore **not** an exploit.
2. **Clinic scoping is enforced server-side.** `clinic_slug` is validated against the doctor's clinic; mismatched doctor/service pairs are rejected; `medical_record_id` linkage requires the same pet **and** the same clinic.
3. **Duplicate submission is blocked for GET-only retries.** `RetryInterceptor` refuses to retry non-GET methods — correct for money paths.
4. **Payment status is never taken from the WebView URL.** URL-derived status is only a hint; `resolveFinalStatus`/`getTransactionStatus` query the backend/Midtrans before marking success.
5. **Logout is thorough when invoked.** `AuthRepository.logout()` clears device token, interceptor token, Firebase session, notification cache, medical-record cache, HTTP cache, offline cache, then session prefs (`AuthRepository.kt:665-700`).
6. **Caregiver bookings cannot be paid by the caregiver** — routing sends them to detail, not payment (`PetHealNavHost.kt`, `isCaregiverBooking` branch).
7. **Caregivers are scope-limited server-side** via `PetAccess::accessiblePetIds` in booking validation.

## D.2 Finding table

| ID | Feature | Expected | Actual / suspected | Evidence | Impact | Sev |
|---|---|---|---|---|---|---|
| FUN-01 | Booking creation | One booking per deliberate user action | Submit CTA stays enabled while `isLoading` (only the label swaps to a spinner); `createBooking()` has no re-entrancy guard | `BookingsScreen.kt:4071-4080` (`enabled = canProceed`), `BookingViewModel.kt:1117-1145` | Double POST `/bookings` → duplicate appointment + duplicated payment initiation whenever the slot still has capacity | **High** |
| FUN-02 | Medication reminder | Tapping the reminder opens the prescription | Receiver puts `medical_record_id`; `MainActivity` returns early unless `navigate_to` exists | `MedicationReminderReceiver.kt:34`, `MainActivity.kt:93` | Reminder is a dead end; user must hunt for the record | **Medium** |
| FUN-03 | Medication reminder | Daily reminder survives reboot | `setInexactRepeating` only; no `BOOT_COMPLETED` receiver, no `RECEIVE_BOOT_COMPLETED` permission | `MedicationReminderScheduler.kt:70-86`, `AndroidManifest.xml` | All medication reminders silently stop after a restart; Doze can delay them by hours | **Medium** |
| FUN-04 | Medication reminder | One card per medicine | Notification id = `10_000 + recordId` (per record, not per medicine) | `MedicationReminderReceiver.kt:55` | Two medicines in one prescription overwrite each other | **Low** |
| FUN-05 | Error recovery | Retry only when retry can succeed | A 404 booking renders "Booking tidak ditemukan", a "Coba Lagi" button, and the same sentence again as a snackbar; no app bar/title | Observed on device (deep link `petheal://open/booking/999999`) | Dead retry control on an unrecoverable state; user has no context | **Low** |
| FUN-06 | Home setup checklist | Consistent row semantics | "Data hewan" row renders no status text while the other four render "Selesai" | Observed + `uiautomator` (row spans 183..975 with no trailing node) | User cannot tell if the item is pending or broken | **Low** |
| FUN-07 | Pets empty state | One primary action | Two CTAs for adding a pet | `PetsScreen.kt:612` + empty-state button | Duplicate decision point | **Low** |
| FUN-08 | Profile identity | Full email + join date | Email and "Sejak …" are both ellipsised | Observed | Account identity partly unreadable | **Low** |
| FUN-09 | Booking slot freshness | Reject stale slot | Re-validated on submit (`isSlotExpired`) and 409/`slot_unavailable` handled by clearing the time and reloading slots | `BookingViewModel.kt:1130-1185` | — (correct; recorded as strength) | — |
| FUN-10 | Pet-shop online payment | Real money in production | `MIDTRANS_SNAP_URL` hardcoded to `https://app.sandbox.midtrans.com/snap/v2/` in `defaultConfig`, no release override | `build.gradle.kts:53-55`; used at `PetShopOrderDetailViewModel.kt:190` | A production build opens a **sandbox** checkout whenever the backend returns a token without `redirect_url` — a real order can never be paid, or the user "pays" in sandbox and believes it succeeded | **High** |
| FUN-11 | Process death | Form survives system kill | Booking/payment/checkout state lives only in in-memory `MutableStateFlow`; only 5 ViewModels use `SavedStateHandle`, and only for nav args | `BookingViewModel.kt:267`, `SavedStateHandle` census | Backgrounded payment/booking returns to an empty or reloading screen; user loses every selection | **Medium** |
| FUN-12 | Caregiver permissions | Delegated access limited in UI too | Permission model exists and server enforces pet access, but UI still shows medical-record affordances to caregivers | `CaregiverHubScreen.kt`, `ApiService` caregiver PATCH | Caregiver taps entries that fail with 403 → appears broken | **Low** |
| FUN-13 | Notification badge | Accurate unread count | Home loads up to 50 notifications per resume to compute the badge | `HomeViewModel.kt` notification load | Extra payload on every resume; badge stale between refreshes | **Low** |
| FUN-14 | Service request → booking | Booking created only after offer acceptance | Implemented as documented; no client-side booking creation | `ServiceRequestsScreen.kt`, `ApiService` | — (correct) | — |
| FUN-15 | Queue/TTS announcements | Announce once, only when foreground | `QueueAnnouncementLedger.claim(eventId)` is idempotent; TTS only when `AppVisibilityTracker.isForeground`; falls back to sound channel if TTS fails | `PetHealFirebaseService.kt:100-165` | — (well engineered; recorded as strength) | — |

## D.3 Multi-clinic correctness assessment (the exam's favourite question)

The multi-tenant design is **the strongest part of the application's logic**:

- The active clinic is a persisted preference mirrored into `X-Clinic-Slug` by `NetworkInterceptor`, with an explicit `NO_SLUG_HEADER_PATHS` list so login/register never carry a stale tenant.
- Booking explicitly sends the **doctor's** clinic (`clinicSlug = doctor?.clinic?.slug`, `BookingViewModel.kt:841`) so a cross-clinic booking is not silently re-routed by the saved clinic.
- `ClinicContextResolver` exists only to *warn* the user (`ActiveClinicWarning`) when browsing clinic A while the active tenant is B.
- Support/WhatsApp messages deliberately resolve the doctor's clinic, never the saved one (`fallbackToCurrent = false`).
- The backend independently rejects mismatched doctor/service/clinic combinations (422), so the warning is not the only barrier.

**Residual risk (Medium):** `applySelectedClinicAsActive()` silently rewrites the **global** persisted clinic when the user reaches step 3 of booking (`BookingViewModel.kt:1298-1312`). A screen-local choice therefore changes discovery defaults, price comparison context and support routing for the whole app. Defensible product behaviour, but it must be visible to the user ("Klinik aktif: X") and documented, otherwise it is exactly the kind of hidden state an examiner will attack.

---

# E. PERFORMANCE FINDINGS

No main-thread blocking I/O was found in the reviewed hot paths: photo capture/compression runs on `Dispatchers.Default` (`PetsScreen.kt:2493-2504`), receipts/PDFs are written off the composition thread, and `withContext(Dispatchers.IO)` is used where file/cache work happens. Timeouts are explicit (15s connect / 30s read / 45s write) and the connection pool is shared between Retrofit and Coil (`AppModule.kt`). The issues below are therefore about **wasted work**, not about ANRs.

| ID | Area | Finding | Evidence | Impact | Sev |
|---|---|---|---|---|---|
| PERF-01 | Network redundancy | `BookingStartScreen` calls `loadBookingStartData()` on **every** `ON_RESUME`; that function fetches pets, then doctors (cached), then **always** launches a second forced doctor refresh | `BookingStartScreen.kt:130-131`; `BookingViewModel.kt:1244-1270` | ≥3 requests every time the user returns from a dialog/app switch; forced refresh bypasses cache; wasted battery/data on the most latency-sensitive flow | **Medium** |
| PERF-02 | Image caching | `respectCacheHeaders(false)` + 100 MB disk cache + **no cache-busting query** on photo URLs | `AppModule.kt:255-260`, `PhotoUtils.kt:buildPhotoUrl`, no `?v=`/`updated_at` anywhere | A replaced pet/profile photo can keep showing the old image for as long as the disk entry survives; `no-cache` from the server is ignored by design | **Medium** |
| PERF-03 | HTTP cache churn | Every successful non-GET calls `httpCache.evictAll()` (50 MB) while API TTLs are 10–300 s | `AppModule.kt:addNetworkInterceptor` | After any write (mark-read, device-token, chat send) every list re-downloads from the network; the write path also blocks on a full cache sweep | **Low-Med** |
| PERF-04 | Home rendering | `HomeScreen` is a single `Column` + `verticalScroll` containing every section | `HomeScreen.kt:325`, no `LazyColumn` | All sections compose and measure even when far off-screen; refresh recomposes the whole tree | **Low** |
| PERF-05 | Retry blocking | `RetryInterceptor` sleeps on the OkHttp network thread (`Thread.sleep`, ≤2 s) | `RetryInterceptor.kt:80` | Holds a pooled thread during backoff; under bursts this reduces effective concurrency | **Low** |
| PERF-06 | APK size / dead weight | Midtrans UIkit SDK declared but never imported; three `MIDTRANS_*` BuildConfig fields written and never read | `build.gradle.kts:196-199`, `grep com.midtrans` → 0 Kotlin imports | Larger artifact, extra transitive dependencies and attack surface for a feature implemented by hand-rolled WebView | **Low-Med** |
| PERF-07 | Duplicate work in chat | Long-poll loop cancels/restarts polling on every send and re-delays 700 ms on error | `ChatConversationViewModel.kt:120-145, 178-200` | Acceptable, but an SSE/stream-token endpoint is already declared (`chat/stream-token` referenced in cache rules) yet unused → dead contract | **Low** |
| PERF-08 | Startup | Notification channels created after a 400 ms delay in a background scope | `PetHealApplication.kt:37-42` | Deliberate and correct (avoids binder work on first frame) | — |

**Not measurable in this environment:** frame timings, jank, cold-start time, memory high-water mark. There is **no Macrobenchmark module and no baseline-profile generator** in the project (`androidx.profileinstaller` is included, but no `baseline-prof.txt` was found). Any claim of "optimised startup" is therefore unverified.
# F. SECURITY FINDINGS

Reference frameworks: OWASP MASVS v2 (STORAGE, CRYPTO, AUTH, NETWORK, PLATFORM, RESILIENCE), OWASP MASTG, Android security best practice.
Verification status legend: **Confirmed** = proven in code and/or on the audited device. **Potential** = code path exists, exploitability depends on runtime conditions not exercised here.

## F.1 Confirmed vulnerabilities and control failures

### SEC-01 — Session token stored in plaintext in SharedPreferences (defeats the Keystore encryption) — **High**

| Field | Content |
|---|---|
| Category | MASVS-STORAGE-1 / insecure data at rest |
| Component | `PreferencesManager` (session snapshot mirror), `SessionCacheBootstrap`, `NetworkInterceptor` |
| Evidence | `PreferencesManager.kt:243-249` encrypts the DataStore token via `TokenCipher`; `PreferencesManager.kt:262-272` `updateSessionSnapshot()` writes the **raw** token into the `petheal_session_snapshot` SharedPreferences; `SessionCacheBootstrap.kt:38` calls it on every token/clinic emission (i.e. on every login and on every cold start) |
| Device proof | Debug build on the audited device: `run-as … cat files/datastore/petheal_prefs.preferences_pb` → `auth_token` value begins `enc1:` (AES-GCM ciphertext). `run-as … cat shared_prefs/petheal_session_snapshot.xml` → `auth_token_sync` = 53-char value beginning `1519\|…` with **no** `enc1:` prefix (a Laravel Sanctum plaintext token). Both files sit in the same app sandbox. |
| Attack scenario | Any actor who can read app-private storage — root, a rooted/forensically-imaged device, `adb backup` on a debuggable build, a backup/restore tool, or malware with a privileged path — reads a 30-day bearer token directly and replays it against the API from any machine. |
| Impact | Full account takeover for up to the token lifetime; the project explicitly documented this exact threat in `TokenCipher`'s KDoc and then reintroduced it. |
| Remediation | Encrypt in the snapshot too (`TokenCipher.encrypt`), or move the snapshot to `EncryptedSharedPreferences`; better, keep it in memory only and let `SessionCacheBootstrap` populate the interceptor from DataStore at startup (the 1.5 s latch already covers that race). Add an instrumented test asserting no `enc1:`-less token exists in any `shared_prefs` file after login. |
| Verification | **Confirmed** (source + device) |

### SEC-02 — 401 session-expiry teardown leaves the previous account's medical data on disk — **High**

| Field | Content |
|---|---|
| Category | MASVS-STORAGE / broken session termination; cross-account data leak |
| Component | `NetworkInterceptor`, `OfflineCache`, `MedicalRecordRepository`, `OkHttp` disk cache |
| Evidence | On 401: `NetworkInterceptor.kt:119-124` → `preferencesManager.clearSession()` **only**. By contrast, explicit logout clears `medicalRecordRepository.clearCaches()`, `clearHttpCache()`, `offlineCache.clear()` (`AuthRepository.kt:680-688`). `OfflineCache` keys are user-independent constants (`OfflineCache.kt:126-130`: `pets`, `bookings_upcoming`, `medical_records`) and are written by `MedicalRecordRepository.kt:137-139` / `PetRepository.kt:59` / `BookingRepository.kt:216`. |
| Attack scenario | Shared/family device: user A is force-logged-out by token expiry (or any 401). The offline cache still holds A's pet list, upcoming bookings and medical-record summaries. User B logs in; the network is unavailable (plane, clinic basement, server down) → `cachedRecords()` (`MedicalRecordRepository.kt:153-159`) returns A's records labelled "offline, last updated …". No ID check is possible client-side because the cache is not user-scoped. |
| Impact | Disclosure of health data (diagnoses, treatments) of another person. This is the highest-impact *data* finding in the app and the one an examiner will press hardest. |
| Remediation | (a) Call the same full teardown from the 401 path (`offlineCache.clear()`, `clearCaches()`, `cache.evictAll()`); (b) also prefix cache keys with the user id and verify on read; (c) add a regression test that simulates 401 and asserts the cache directory is empty. |
| Verification | **Confirmed** (source; both paths read side-by-side) |

### SEC-03 — Biometric "medical record lock" is bypassable — **High**

| Field | Content |
|---|---|
| Category | MASVS-AUTH / broken access control (client-side security theatre) |
| Component | `MedicalRecordsScreen`, `MedicalRecordDetailScreen`, `NotificationsScreen` routing, `BiometricLock` |
| Evidence | The gate exists only in `MedicalRecordsScreen.kt:171-190` (`LaunchedEffect(state.medicalRecordLockEnabled)` + an "unlock" placeholder). The preference is read nowhere else: `grep medicalRecordLockEnabled` → only `PreferencesManager`, `PreferencesScreen`, `SettingsViewModel`, `MedicalRecordsViewModel`, `MedicalRecordsScreen`. Record **detail** (`medical-records/{id}`), lab results, the booking-detail "rekam medis" action and the notification router (`onOpenMedicalRecord`, `PetHealNavHost.kt:865`) never check it. |
| Attack scenario | Phone unlocked and handed to someone (the exact threat the control is for): the intruder taps a "medical record ready" notification, or opens a booking → "Lihat rekam medis", and reads the full record with no biometric prompt. |
| Impact | The product promises device-credential protection for health data and does not deliver it. A control that can be bypassed in one tap is worse than no control, because the user is told they are protected. |
| Remediation | Introduce a single `MedicalRecordAccessGate` used by every read path (detail, lab, booking link, notification, deep link), keyed on the same preference, with a per-session unlock token in a ViewModel-scoped holder; add a UI test that navigates each entry point with the flag on. |
| Verification | **Confirmed** (source) |

### SEC-04 — Sanity of payment channel: production builds can be pointed at Midtrans sandbox — **High (business/financial)**

| Field | Content |
|---|---|
| Category | Release configuration / integrity of the money path |
| Component | `app/build.gradle.kts`, `PetShopOrderDetailViewModel` |
| Evidence | `defaultConfig` hardcodes `MIDTRANS_BASE_URL`/`MIDTRANS_SNAP_URL` to sandbox hosts (`build.gradle.kts:53-55`); `buildTypes.release` overrides only `ENABLE_HTTP_LOGGING`. The values are then used to build a checkout URL: `"${BuildConfig.MIDTRANS_SNAP_URL}$it"` (`PetShopOrderDetailViewModel.kt:190`). `MIDTRANS_CLIENT_KEY` and `MIDTRANS_MERCHANT_ID` are injected via `local.properties` and **never read in Kotlin**. |
| Attack scenario | Not an attacker-driven exploit but a release-integrity failure: a pet-shop order whose create-payment response has `snap_token` but no `redirect_url` opens a sandbox page. The user sees a Midtrans checkout, "pays", and the order never settles in production — a refund/support incident with real money. |
| Impact | Broken or misleading payment for a revenue feature; also a code smell that the Midtrans SDK path was abandoned but not removed. |
| Remediation | Move payment host to `buildTypes` (prod = `app.midtrans.com`), fail closed if the host does not start with `https://app.midtrans.com` in release, delete the unused `MIDTRANS_*` fields and the unused `com.midtrans:uikit` dependency, and always prefer the server-provided `redirect_url`. |
| Verification | **Confirmed** (build config + call site) |

### SEC-05 — Signing material is not excluded from version control — **Medium**

| Field | Content |
|---|---|
| Category | MASVS-RESILIENCE / secret hygiene |
| Component | `.gitignore`, `keystore/`, `keystore.properties` |
| Evidence | `app/build.gradle.kts:16-25` states "File sengaja berada di luar Git (.gitignore)". The `.gitignore` contains `local.properties` and `app/google-services.json` but **no** `keystore.properties`, `*.jks`, or `*.keystore`. The repository folder contains `keystore.properties` (RELEASE_STORE_PASSWORD / RELEASE_KEY_PASSWORD in plaintext) and `keystore/petheal-release.jks`. |
| Impact | If this project is ever initialised in git and pushed (the normal next step for a final project), the release signing key and its passwords are published — enabling forged updates for the same applicationId. |
| Remediation | Add `keystore.properties`, `*.jks`, `*.keystore`, `*.pepk` to `.gitignore` today; rotate the key before any future publication; load secrets from environment variables in CI. |
| Verification | **Confirmed** (file listing + `.gitignore` content) |

### SEC-06 — In-app payment WebViews have no host allowlist and a naive completion heuristic — **Medium**

| Field | Content |
|---|---|
| Category | MASVS-PLATFORM / unsafe WebView usage; phishing surface |
| Component | `PetShopPaymentWebView`, `PaymentScreen` payment WebView |
| Evidence | Both WebViews enable JavaScript and set `shouldOverrideUrlLoading` to `return false` for **every** `http(s)` URL (`PetShopPaymentWebView.kt:88-112`, `PaymentScreen.kt:493-548`) → the WebView will follow a redirect to any third-party host. Completion detection matches bare substrings: `markers = ["…","success","settlement","berhasil"]` (`PetShopPaymentWebView.kt:235-250`, `PaymentScreen.kt:626-637`), so any URL containing `success` anywhere triggers `onCompleted()`. `onReceivedError` for any non-http scheme also completes the payment. |
| Attack scenario | (1) A compromised/parked merchant page or an injected redirect shows an attacker-controlled page **inside the app's payment sheet** with JS enabled — a credible card/e-wallet phishing surface. (2) "Success" detection fires the sync + result dialog prematurely, which then must be corrected by the server poll (state confusion, repeated dialogs). |
| Impact | Phishing inside a trusted app frame; confusing premature "success" flows. Direct financial loss is mitigated by server-side verification (see D.1 #4), which is why severity is Medium and not Critical. |
| Remediation | Allowlist `*.midtrans.com` / `*.sandbox.midtrans.com` (and the exact redirect hosts) in `shouldOverrideUrlLoading`, open anything else in Custom Tabs; replace substring matching with an explicit `order_id`/`transaction_status` parse of the finish URL, and never treat generic `success` as completion. |
| Verification | **Confirmed** (source) |

### SEC-07 — Lock-screen disclosure of medical content — **Medium**

| Field | Content |
|---|---|
| Category | MASVS-PLATFORM / privacy of notifications |
| Component | `PetHealFirebaseService.showNotification` |
| Evidence | Builder at `PetHealFirebaseService.kt:229-250` sets title/body/bigText/category but **no** `setVisibility(VISIBILITY_PRIVATE)`, no `setPublicVersion`, no `setLocalOnly`, and no redacted body. Titles/bodies are server-supplied and include pet name, doctor name, room and queue labels. |
| Impact | Anyone near a locked phone reads "Waktunya obat Milo — Amoxicillin 250mg" or a diagnosis-adjacent message. |
| Remediation | `setVisibility(NotificationCompat.VISIBILITY_PRIVATE)` + a public version ("PetHeal — pengingat baru"), and drop pet/medicine names from the public version. |
| Verification | **Confirmed** (source) |

### SEC-08 — Custom-scheme deep link in an exported `MainActivity` — **Low**

| Field | Content |
|---|---|
| Category | MASVS-PLATFORM / deep link surface |
| Component | `AndroidManifest.xml` (`petheal://open` browsable), `MainActivity.handleDeepLink` |
| Evidence | Any app or web page may fire `petheal://open/booking/<id>`; the activity is exported (required for the launcher) and the handler routes on path segments with no origin check. Payloads are ids only, and every target screen re-fetches from the server with the user's token. |
| Impact | Nuisance navigation / UI spoofing setup; no direct data disclosure observed. Id fields are not attacker-controllable beyond integers. |
| Remediation | Prefer Android App Links (`https://…` with `autoVerify`) for anything shared externally; if the custom scheme must stay, treat it as untrusted input (already the case) and consider a route allowlist. |
| Verification | **Confirmed** (manifest + handler); exploitability limited — **Potential** for social-engineering chains |

### SEC-09 — Deprecated `android.media.ExifInterface` — **Low**

| Field | Content |
|---|---|
| Category | MASVS-CODE / vulnerable platform API |
| Evidence | `ImageCompressor.kt:7` imports `android.media.ExifInterface`; lint flags `[ExifInterface]` with "known security bugs in older versions". |
| Impact | Parsing attacker-influenced image metadata with a known-buggy parser on older API levels (minSdk 24). |
| Remediation | Switch to `androidx.exifinterface.media.ExifInterface` (also fixes orientation consistency). |
| Verification | **Confirmed** (lint) |

## F.2 Potential / needs runtime verification

| ID | Risk | Why not confirmed |
|---|---|---|
| SEC-10 | **Device-identity spoofing**: `X-Device-Id` is a client-generated UUID stored in SharedPreferences (`PreferencesManager.kt:103-115`) and is used server-side for lockout and device lists. Any client can send an arbitrary value, so an attacker rotating `X-Device-Id` defeats per-device lockout. | Requires backend rate-limit configuration review and an authenticated probe; not exercised. |
| SEC-11 | **No token rotation / no refresh token**: a single Sanctum token with a long lifetime and no rotation. Compromise window equals token lifetime. | Policy decision, not observable as a vulnerability without server session TTL review. |
| SEC-12 | **Chat/receipt/medical PDFs written to shared storage** (`MediaStore.Downloads`, `Pictures`) remain after logout. A second user of the device can read previously exported PDFs/receipts in the Files app. | Files are user-visible by design; severity depends on product policy. Recommend a "clear exported documents on logout" action and a note in the privacy screen. |
| SEC-13 | **`ClipData` / screenshot exposure**: no `FLAG_SECURE` on screens displaying medical records, and no clipboard hygiene around OTP codes. | Only exploitable with a malicious background app; not tested. |
| SEC-14 | **Turnstile JS bridge**: `addJavascriptInterface` on a page that loads a remote script (`challenges.cloudflare.com`). The bridge exposes only `onToken`/`onFailure`, so remote code cannot pivot into the app beyond supplying a token, but the interface is live on a web-origin page. | Constrained by design; recommend keeping token validation strictly server-side (it is). |

## F.3 Controls verified as correctly implemented (do not "fix" these)

| Control | Evidence |
|---|---|
| Cleartext traffic blocked, system trust anchors only, no user CA | `res/xml/network_security_config.xml` (`cleartextTrafficPermitted="false"`, `<certificates src="system"/>`) |
| Backups disabled + `dataExtractionRules` exclude `sharedpref`/`datastore` | `AndroidManifest.xml` (`allowBackup="false"`), `backup_rules.xml`, `data_extraction_rules.xml` |
| Only one exported component (the launcher activity); services/receivers `exported="false"` | `AndroidManifest.xml` |
| Session token AES-GCM encrypted at rest in DataStore, key non-exportable in AndroidKeyStore, random IV, `setRandomizedEncryptionRequired(true)` | `TokenCipher.kt:36-98` |
| No hardcoded API keys/secrets in Kotlin | `grep -iE "(api_key|secret|server_key)\s*=\s*\"` → 0 hits; keys come from `local.properties` at build time |
| HTTP logging disabled in release and `Authorization` redacted in debug | `build.gradle.kts` `ENABLE_HTTP_LOGGING`, `AppModule.kt` `redactHeader("Authorization")` |
| No token/PII in log statements | Reviewed all `Log.*` sites: order ids, record ids, HTTP codes only |
| Authorization is never client-only for data: every list/detail is re-fetched with the bearer token and the backend scopes by `user` / `PetAccess` | `ApiService` + backend controllers |
| Payment amount and status are server-authoritative | `PaymentController.php:206-240`, `MidtransWebhookController.php` (signature + gross_amount check) |
| Sentry PII scrubbing enabled, `isSendDefaultPii = false` | `SentryScrubber.kt`, `PetHealApplication.kt:88-99` |
| Biometric prompt allows device credential fallback and handles absence of hardware | `BiometricLock.kt:19-45` |
| Destructive account deletion requires typed confirmation **and** an emailed OTP | `ProfileScreen.kt:262-345`, `ApiService` delete-account OTP endpoints |

---

# G. ARCHITECTURE AND CODE QUALITY FINDINGS

## G.1 What the architecture actually is

```
MainActivity (FragmentActivity, edge-to-edge)
   └─ Compose NavHost (45 destinations, route-based, NavGate anti-double-tap)
        └─ Screen composables (35 files) ── hiltViewModel() ──► 37 ViewModels
              └─ 23 @Singleton repositories ──► Retrofit ApiService (139 endpoints)
                    ├─ OkHttp (auth/tenant headers, retry, TTL cache, offline cache)
                    ├─ OfflineCache (JSON files in filesDir)
                    ├─ DataStore (prefs) + SharedPreferences (sync snapshot, device id)
                    └─ Firebase (Auth, Messaging), Midtrans (WebView), TTS, MediaStore
```

Layering is respected in the *direction* of dependencies (UI never calls `ApiService` directly — the codebase comments even call this out as a Phase-7 fix). State is `StateFlow` + `collectAsStateLifecycleAware` (a hand-rolled `repeatOnLifecycle` collector, justified in `LifecycleAwareState.kt`). DI is Hilt throughout. There is a coherent `DesignTokens`/`Brand`/`Color` token layer, `NavGate`, `ErrorState`/`EmptyState`/`SkeletonLoading`, and shared formatters.

## G.2 Findings

| ID | Finding | Evidence | Practical consequence | Sev |
|---|---|---|---|---|
| ARC-01 | **God screen files.** `BookingsScreen.kt` = 4,262 lines / 21 composables (it also *contains* CreateBooking and BookingDetail); `PetsScreen.kt` = 3,251 / 25; `MedicalRecordsScreen.kt` = 2,897 / 39; `HomeScreen.kt` = 2,083 / 23 | `wc -l`, `grep -c "^@Composable"` | Any change risks unrelated regressions; IDE navigation, code review and testing all degrade; merge conflicts are unavoidable with >1 developer | **High** |
| ARC-02 | **No feature modularisation.** Single `:app` module, one source root, screens/ViewModels/repositories grouped only by package | `settings.gradle.kts` (one module) | Cannot build in parallel, cannot enforce dependency boundaries, cannot reuse the pet-shop/booking features independently | **Medium** |
| ARC-03 | **Repository responsibilities are uneven.** Some repositories own caching + error mapping + message localisation (`BookingRepository`, `MedicalRecordRepository`), others are thin Retrofit wrappers (`SecurityRepository`, `DeviceTokenRepository`); user-facing Indonesian copy is hardcoded *inside* data layer (`BookingRepository.getErrorMessage`) | `BookingRepository.kt:38-50` | Error text can never be localised; data layer knows about UI wording; behaviour differs per feature | **Medium** |
| ARC-04 | **Global mutable singletons** for cross-cutting concerns: `object SessionEvents` (process-wide SharedFlow), `QueueAnnouncementLedger`, `AppCoroutineScope`, plus mutable caches inside `NetworkInterceptor` | `SessionEvents.kt`, `NetworkInterceptor.kt:40-50` | Hard to test, order-dependent behaviour, hidden coupling between networking and navigation | **Medium** |
| ARC-05 | **Four navigation mechanisms for one concern**: `goTo/goBack` + `NavGate`, `navigateToTab`, `navigateBackOrHome`, and raw `navController.navigate` inside payment branches | `PetHealNavHost.kt:95-110, 430-470, 980-1010` | Rule duplication; every new screen must remember which helper to use (the file's own comments admit past bugs from using the wrong one) | **Low** |
| ARC-06 | **Dead / contradictory configuration**: `DarkColorScheme` unreachable; `MIDTRANS_CLIENT_KEY`, `MIDTRANS_MERCHANT_ID`, `MIDTRANS_BASE_URL` written but never read; `com.midtrans:uikit` unused; `chat/stream-token` referenced in docs/cache rules but no API; legacy aliases `BgDark`/`SurfaceDark` aliasing *light* tokens; 24 unused resources reported by lint | `Theme.kt:39-53`, `build.gradle.kts`, `ProfileScreen.kt:74-77`, lint `[UnusedResources]` | Readers are misled; `BgDark` naming actively invites a future dark-mode bug | **Low-Med** |
| ARC-07 | **Two dependency-version sources.** `gradle/libs.versions.toml` exists but `app/build.gradle.kts` hardcodes every dependency; the catalog is stale (firebase-bom 32.7.0 vs 33.8.0, play-services-auth 20.7.0 vs 21.0.0). Lint: 36 × `[UseTomlInstead]` | lint report, `libs.versions.toml` | Version drift; the file intended to be the source of truth is fiction | **Medium** |
| ARC-08 | **Testability is structurally hard**: no `Clock`/id/time provider injected (some utils take a lambda, most do not), Android `Context` reached from utilities, ViewModels construct requests inline | e.g. `PreferencesManager` blocking reads, `BookingSlotAvailability` (good: pure, tested) | Only pure functions are testable; that is exactly the shape of the current test suite | **Medium** |
| ARC-09 | **Naming and dead-name debt**: `PetHealTransitions`, `ClinicTheme`, `SentryScrubber` fine, but `bg.copy(alpha…)` gradients in `BookingsScreen:1909`, duplicated imports (5 duplicate import lines in 3 files), duplicated `remember` import in `PetHealNavHost` | duplicate-import scan | Signals that `kotlin-compiler` warnings/lint are not part of the workflow | **Low** |
| ARC-10 | **No feature flags / no remote config** for a 45-screen app with seasonal features (pet shop, service requests) | code census | Every feature ships in the binary with no kill switch — risky for a payment feature | **Low** |

## G.3 Scalability judgement

At the current size (≈69k LOC, 45 destinations, 3 major business domains: clinic booking, medical records, pet shop) the architecture still *works*. It will not survive the next 30k LOC: the three largest screen files already hold multiple screens each, there is no domain layer to stop business rules leaking into composables (e.g. `canProceed`/`missingSteps` computed in UI, price formatting in UI), and there is no CI gate (lint red, no UI tests). The correct move is **not** a rewrite but a split: `:core:designsystem`, `:core:network`, `:feature:booking`, `:feature:records`, `:feature:petshop`, plus one Composable file per screen and one ViewModel per screen.

---

# H. ACCESSIBILITY AND REAL-WORLD USABILITY FINDINGS

| ID | Check | Result | Evidence | Sev |
|---|---|---|---|---|
| A11Y-01 | Font scaling | **Fails at 130%.** Bottom-nav "Profil" label renders inside a 40px-wide slot (bounds `[962,2201][1002,2254]`) on a 1080px screen → ellipsised; labels touch each other; "Rekam Medis" ends at x=916 and "Profil" begins at x=962 | `uiautomator` dump at `font_scale=1.3`; `PetHealBottomNav.kt:259-267` (`fontSize = 11.sp`, `maxLines = 1`) | **High** |
| A11Y-02 | Minimum text size | 193 text nodes below 11sp (7.5, 8, 8.5, 9, 9.5, 10, 10.5sp) — below Material 3's `labelSmall` (11sp) and well below `bodySmall` (12sp) | `grep` census of `fontSize =` | **Medium** |
| A11Y-03 | Touch targets | Good in principle: `Dimens.MinTouchTarget = 48.dp` and `minTapTarget()` exist; icon buttons inspected have `contentDescription`. Not verified exhaustively across 68 `IconButton` sites | `CommonComponents.kt:65-84`, spot checks | Low risk |
| A11Y-04 | Screen-reader semantics | 0 `heading()`, 4 `semantics { }` blocks, 250 `contentDescription = null` (mostly decorative icons, but also removes landmark structure). OTP has 6 unlabelled inputs | `grep` census, `OtpInput.kt` | **Medium** |
| A11Y-05 | Colour contrast | Brand green `#18C964` on white for small text and `TextTertiary #94A3B8` on `#FFFFFF` (≈2.6:1) appear in labels at 10–11sp. Primary green on white at 11sp fails WCAG AA (4.5:1) for text | `Color.kt`, `Brand.kt`, observed grey captions | **Medium** |
| A11Y-06 | Dark mode | Not supported at all (see UX-09), despite defined palette | `Theme.kt:55` | **Medium** |
| A11Y-07 | Orientation / large screens | Landscape unusable; no `windowSizeClass`, no adaptive layouts, no `screenOrientation` lock | observed; `build.gradle.kts` | **Medium** |
| A11Y-08 | Localisation readiness | `supportsRtl="true"` in the manifest, but 27 deprecated non-mirrored `Icons.Filled.ArrowBack`, 338 hardcoded strings, one locale, dates formatted with `Locale.getDefault()` in 4 places and `Locale("id","ID")` in 3 → inconsistent | `grep`, `SimpleDateFormat` sites | **Medium** |
| A11Y-09 | Currency/date formatting | `formatRupiah` uses `String.format` with default locale then string-replaces separators (`Formatters.kt:24`); lint `[DefaultLocale]` ×7 | lint + source | **Low-Med** |
| A11Y-10 | Keyboard behaviour | Forms use `ImeAction.Next/Done` and `KeyboardType` correctly in Login; OTP auto-advances; no `imePadding()` was found in the reviewed scroll containers, so the keyboard can cover the submit button on short forms | `grep imePadding` → 0, `LoginScreen.kt:286-321` | **Low-Med** |
| A11Y-11 | Slow / unstable network | Handled well: offline banners with "last updated", GET-only retry with backoff, optimistic UI avoided, cache TTLs | `OfflineCacheBanner`, `RetryInterceptor`, `OfflineCache` | — (strength) |
| A11Y-12 | Older devices (minSdk 24) | `isCoreLibraryDesugaringEnabled = true` for `java.time` (correct); `Settings.ACTION_APP_NOTIFICATION_SETTINGS` used on API 24–25 would crash if reached without a guard (lint `[InlinedApi]` ×4) | `build.gradle.kts:96-100`, `HomeScreen.kt:283-292` | **Low** |

**Practical usability verdict:** the app is comfortable at 100% font scale on a 1080p phone in portrait, and uncomfortable for exactly the populations that matter in a clinic waiting room (elderly users with enlarged text, one-handed use in landscape, screen-reader users).

---

# I. TESTING AND VERIFICATION RESULTS

## I.1 Executed in this audit

| Check | Command | Result |
|---|---|---|
| Debug build | `./gradlew assembleDebug --offline` | **PASS** (5m46s, 51 tasks) |
| Unit tests | `./gradlew testDebugUnitTest --offline` | **PASS** — 141 tests, 0 failures, 1 skipped (`BackendIntegrationTest.register asks for an OTP…`, environment-dependent) |
| Lint (debug) | `./gradlew lintDebug --offline` | **FAIL** — `1 errors, 100 warnings`; error: `[JavascriptInterface]` at `TurnstileBox.kt:301` |
| Install / launch | `adb shell am start .MainActivity` on Infinix X6855, Android 16 | **PASS** — no crash, no ANR, no red screen |
| Screen rendering | 8 screenshots (Home, Home bottom, Pets, Bookings, Profile top/bottom, Clinic discovery, font-scale 130%, landscape, deep-link error) | Rendered; defects recorded in §C |
| Deep link robustness | `petheal://open/booking/999999` | Handled error state (no crash) but UX problems (FUN-05) |
| Runtime log | `adb logcat` filtered on the package | **No FATAL / AndroidRuntime entries** during the session |
| Storage inspection | `run-as` on `shared_prefs/` and `files/datastore/` | Confirmed SEC-01 (plaintext snapshot vs encrypted DataStore) |

## I.2 Test-suite composition (the real gap)

| Test class count | What it actually tests |
|---|---|
| 20 unit classes / 141 tests | Pure functions and contract parsing: slot availability, phone numbers, password rules, PDF file naming, query flags, queue announcement text, offline file store, Midtrans method mapping, refund-account logic, plus 9 live-backend contract tests |
| 1 instrumented class / ~6 tests | `TokenCipher` round-trip and `OfflineFileStore` on a real device |

**Missing entirely:**
- Compose UI tests (0), Espresso UI tests (0), `testTag` hooks (0) → **no regression protection for any of the 45 screens**.
- ViewModel tests (0) → the duplicate-submit guard (FUN-01), session-expiry teardown (SEC-02) and biometric gate (SEC-03) have no test that would have caught them.
- Navigation tests (0) despite `NavigationStabilityFixesTest` existing — that class tests route *strings*, not navigation behaviour.
- Screenshot/visual tests (0).
- Macrobenchmark / baseline profile (0).
- Security regression test asserting "no plaintext token in storage" (0) — which is exactly why SEC-01 came back after being fixed.

## I.3 Quality-gate reality

`.github/` workflows exist but the local gate is red: `lintDebug` fails on an error that has been shipping for several versions, and 100 warnings (7 × `DefaultLocale`, 4 × `InlinedApi`, `ExifInterface`, 24 × `UnusedResources`, 36 × `UseTomlInstead`, deprecated `Divider` ×66, deprecated `ArrowBack` ×27) are tolerated. A project that cannot pass its own static analysis cannot claim production readiness.

---

# J. CRITICAL ISSUES THAT MUST BE FIXED BEFORE PRODUCTION

| Rank | ID | Issue | Blocking reason |
|---|---|---|---|
| 1 | SEC-02 | Cross-account medical data survives session expiry | Health-data disclosure between users on one device |
| 2 | SEC-01 | Plaintext bearer token in SharedPreferences | Account takeover; negates the encryption that was explicitly built |
| 3 | SEC-03 | Biometric record lock bypassed by notification / detail / booking paths | False security promise on health data |
| 4 | FUN-01 | Booking CTA re-entrant during submit | Duplicate financial transaction |
| 5 | FUN-10 / SEC-04 | Midtrans sandbox host in release config | Cannot take real payment; possible false "paid" belief |
| 6 | ARC-01 | God screens (4,262 / 3,251 / 2,897 lines) | Change safety; every future fix is a regression risk |
| 7 | TST-01 / I.2 | No UI or ViewModel tests; lint red | No enforceable definition of "done" |
| 8 | A11Y-01 | Navigation unusable at 130% font scale | Excludes the primary accessibility audience |
| 9 | SEC-05 | Signing key + passwords not gitignored | Catastrophic if the project is published |
| 10 | FUN-03 | Medication reminders die on reboot | Health-adjacent feature that silently stops working |

---

# K. PRIORITIZED REMEDIATION ROADMAP

## P0 — Critical security and data integrity (do first, one sprint, all must be verified by a test)

| Task | Files | Acceptance |
|---|---|---|
| K1 Encrypt or remove the plaintext session snapshot | `PreferencesManager.kt:262-272`, `SessionCacheBootstrap.kt:38`, `TokenCipher.kt` | Instrumented test: after login, no value in any `shared_prefs` file starts with a digit+`\|` token pattern; `cachedSessionTokenNow()` still returns the token |
| K2 Unify session teardown | `NetworkInterceptor.kt:119-124` → call the same teardown used by `AuthRepository.logout` (cache, offline, HTTP, medical) | Test: simulate 401, assert `files/offline-cache` empty and `medicalRecordRepository` caches cleared |
| K3 Enforce the medical-record lock on every read path | new `MedicalRecordAccessGate`, used by `MedicalRecordsScreen`, `MedicalRecordDetailScreen`, `LabResultsScreen`, `NotificationsScreen`, `BookingDetailScreen`, deep-link router | UI test per entry point with flag enabled |
| K4 Guard booking submission | `BookingViewModel.createBooking` early-return on `isLoading`/`isCreated`; `enabled = canProceed && !state.isLoading` | ViewModel test: two rapid calls → exactly one repository call |
| K5 Fix the payment environment | `build.gradle.kts` (`buildTypes.release` overrides), delete unused `MIDTRANS_*` + `com.midtrans:uikit`, assert `https://app.midtrans.com` in release | Release build check + unit test on the URL builder |
| K6 Gitignore signing material | `.gitignore` | `git status` clean after adding `keystore.properties`, `*.jks` |

## P1 — High-impact functional, security and stability

| Task | Files | Acceptance |
|---|---|---|
| K7 Make lint green | `TurnstileBox.kt` (explicit interface type or `@Suppress("JavascriptInterface")` with a comment), fix `DefaultLocale` ×7, `ExifInterface`, `InlinedApi` guards | `./gradlew lintDebug` exits 0 |
| K8 Medication reminders that survive reboot | add `BOOT_COMPLETED` receiver + `RECEIVE_BOOT_COMPLETED`, reschedule from persisted prescriptions, per-medicine notification id, route tap to the record (`navigate_to=notification_target` + `medical_record_id`) | Manual reboot test + unit test on the request-code/id mapping |
| K9 Payment WebView hardening | host allowlist in both WebViews; strict finish-URL parse; drop `success`/`berhasil` substring matching | Unit tests for the URL classifier (positive + negative cases) |
| K10 Notification privacy | `VISIBILITY_PRIVATE` + public version without pet/medicine names | Review screenshot of lock screen |
| K11 Fix font-scale breakage | `PetHealBottomNav` — scale label to `labelSmall`, allow 2 lines or switch to icon-only above 115%; verify at 130% and 200% | Screenshot + `uiautomator` bounds at 130% |
| K12 Decide orientation strategy | either `android:screenOrientation="portrait"` (documented) or make the three highest-traffic screens adaptive | Product decision recorded; landscape no longer broken |
| K13 Process-death safety for booking/payment | `SavedStateHandle` or persisted draft for selections | Kill-and-restore manual test |
| K14 Replace `READ_MEDIA_IMAGES` with Photo Picker | `PetsScreen`, `ProfileScreen` | Manifest without media permission; picking still works |

## P2 — Important UI/UX, architecture and performance

| Task | Files | Acceptance |
|---|---|---|
| K15 Enforce the design system | replace the 18 non-token radii and the 1 `PetHealSpacing` usage; move sub-11sp text to tokens; add a lint/CI script that fails on `RoundedCornerShape(<literal>.dp)` and `fontSize = ` outside `theme/` | grep-based CI check with 0 hits |
| K16 Split god screens | `BookingsScreen` → `CreateBookingScreen.kt`, `BookingDetailScreen.kt`, `InvoiceCenter.kt`, `BookingsScreen.kt`; `PetsScreen` → list/detail/forms; `MedicalRecordsScreen` → list/detail/export | Each file < 700 lines; build green |
| K17 Extract string resources | move 338 hardcoded strings to `strings.xml`; add `values-in`/`values-en` if localisation is in scope | Lint `HardcodedText` clean on `Text("…")` |
| K18 Unify error/empty states | 23 remaining screens onto `ErrorState`/`EmptyState`, with retry only for retryable errors | Design review + no duplicate snackbar+state |
| K19 Fix profile/home content defects | truncation (email, join date), duplicate "Pemilik hewan", duplicate pet CTA, missing checklist status label | Visual review |
| K20 Performance pass | drop the forced doctor refresh on every resume (`BookingViewModel.loadBookingStartData`), add cache-busting to photo URLs, replace `evictAll()` with targeted invalidation, `LazyColumn` for Home | Network-inspector count per resume ≤ 2 |

## P3 — Polish and maintainability

| Task |
|---|
| K21 Delete dead code: `DarkColorScheme` (or wire a real dark theme), legacy `BgDark`/`SurfaceDark` aliases, unused resources (24), unused BuildConfig |
| K22 Fix duplicate imports, deprecated `Divider` → `HorizontalDivider`, `Icons.Filled.ArrowBack` → `AutoMirrored` |
| K23 Migrate `libs.versions.toml` to be the single dependency source (or delete it) |
| K24 Add `heading()` semantics and per-field labels for OTP; raise contrast of tertiary text |
| K25 Collapse the four navigation helpers into one `PetHealNavigator` |
| K26 Add Macrobenchmark + baseline profile; publish startup numbers instead of claims |

---

# L. EXAMINER'S FINAL VERDICT

## L.1 Maturity assessment

| Dimension | Score (0–10) | Justification (evidence-based) |
|---|---|---|
| **Feature completeness** | **8.5** | 45 destinations covering auth (email/Google/OTP/captcha), pets + weight + vaccination, clinic discovery + price comparison, doctors/slots, booking + DP + pay-at-clinic, Midtrans in-app payment, medical records + PDF export, lab results, prescriptions, caregiver sharing, chat, service requests, pet shop with checkout/receipt/pickup pass, notifications, device security, privacy requests. Nothing essential to the domain is missing. |
| **Architecture** | **5.5** | Correct dependency direction, DI, repositories, ViewModels — but 4,262-line screens, no domain layer, no modularisation, four navigation helpers, dead configuration. Comprehension is possible today; change safety is not. |
| **Code quality** | **6.0** | Highly documented (KDoc explaining *why*), defensive parsing, consistent naming in utilities. Undermined by giant files, duplicated mechanisms, dead code, stale version catalog, and tolerance of 100 lint warnings. |
| **UI/UX maturity** | **6.5** | Coherent visual identity and genuinely good information architecture on Home/Profile/Booking, but token discipline absent, font-scale breakage, landscape breakage, duplicated CTAs, truncation, no dark mode. |
| **Security maturity** | **5.0** | Strong infrastructure (no cleartext, no backups, Keystore encryption, server-authoritative payments, tenant checks) with three serious control failures (plaintext snapshot, incomplete session teardown, bypassable biometric gate) plus an unprotected signing key. Two of the three were *known* threats the project documented and then failed to apply consistently. |
| **Performance maturity** | **6.0** | Sensible network configuration, background image work, caching with TTLs. Problems: redundant resume fetches, stale-image cache policy, cache churn, non-lazy home, no measurement harness. |
| **Testing maturity** | **3.0** | 141 passing unit tests (real, verified) but zero UI/ViewModel/navigation tests and a red lint gate. The duplicate-submit and bypass findings are exactly what missing tests produce. |
| **Documentation** | **7.5** | Rich inline rationale, and a large pre-existing audit/report corpus in the repository. Weakness: documentation states guarantees the code does not deliver in all paths (e.g. "no gradients on cards", "file berada di luar Git (.gitignore)", "token disimpan terenkripsi"), which is worse than silence for an examiner. |
| **Production readiness** | **3.0** | Not shippable: P0 list blocks it. |

**Weighted overall: ~5.8 / 10** — a strong *project*, a medio**cre *product*.

## L.2 The five hardest questions an examiner can ask (and the honest answer)

**1. "Show me where the session token is stored, and prove it is encrypted."**
*Answer:* It is stored twice. In DataStore it is AES-GCM ciphertext (`enc1:` prefix) protected by a non-exportable AndroidKeyStore key — correct. In `shared_prefs/petheal_session_snapshot.xml` the same token is stored **in plaintext** by `updateSessionSnapshot()` (`PreferencesManager.kt:262-272`), written on every login and every cold start. The encryption is therefore defeated. This is verifiable on the device with `run-as` in under a minute. *(SEC-01)*

**2. "A token expires while user A is logged in. What happens to A's data on the device?"**
*Answer:* On any 401, `NetworkInterceptor` clears only the session preferences. The offline cache of pets, upcoming bookings and medical-record summaries, the in-memory medical-record cache, and the 50 MB HTTP cache are **not** cleared — although explicit logout does clear them. If the next user opens the app offline, `MedicalRecordRepository.cachedRecords()` returns the previous account's records with no user check. *(SEC-02)*

**3. "Turn on the medical-record lock, then read a medical record without unlocking."**
*Answer:* Open the notification "hasil rekam medis siap", or open a booking → "Lihat rekam medis". The biometric prompt only exists in `MedicalRecordsScreen`; the detail screen, lab results and the notification router never consult the setting. *(SEC-03)*

**4. "Double-tap 'Buat booking'. How many bookings are created?"**
*Answer:* The button's `enabled` state depends only on `canProceed`; while `isLoading` it merely shows a spinner. `createBooking()` has no re-entrancy guard, so it can issue two `POST /bookings`. The server rejects the second only if the slot is full — with capacity > 1 you get two appointments and two payment prompts. *(FUN-01)*

**5. "Show me a UI test that proves the booking flow still works after your last change."**
*Answer:* There is none. The project has zero Compose UI tests, zero ViewModel tests, zero `testTag`s and one instrumented class that only tests token encryption and the file cache. `./gradlew lintDebug` currently fails. Any claim of "tested" for the 45 screens is unsupported. *(TST-01, I.2)*

## L.3 One-paragraph verdict

PetHeal Android demonstrates real engineering competence — multi-tenant awareness, server-authoritative financial logic, defensive networking, and a consistent visual identity — and it is far beyond a typical final project in scope. It fails the production bar for three reasons that are *systemic rather than accidental*: security controls exist but are applied to only one of two parallel code paths; the design system exists as documentation but not as enforced constraints; and the quality gate (lint + UI tests) is red or absent, so nothing stops the first two from happening again. Fix the six P0 items in §K, make lint green, and add a UI test per critical journey, and this becomes a defensible product rather than a very good demonstration.

## L.4 If only three things are done before the defence

1. **SEC-02 + SEC-01 together** (one commit: encrypted snapshot + unified teardown) — this converts the hardest examiner question from a failure into a strength, because the mechanism already exists and only needs to be applied consistently.
2. **K4 (booking guard) + K7 (lint green)** — one afternoon, removes a financial defect and turns the quality gate green.
3. **A3 (accessibility at 130%/landscape)** — the fastest visible improvement an examiner can check on the spot by changing the system font size.

---

# APPENDIX

## A.1 Evidence index (primary files)

| Evidence | Path |
|---|---|
| Manifest, deep link, permissions, backup rules | `app/src/main/AndroidManifest.xml`, `res/xml/*.xml` |
| Build, signing, Midtrans env, logging flags | `app/build.gradle.kts`, `.gitignore`, `local.properties.example` |
| DI, OkHttp cache policy, Coil policy, timeouts | `di/AppModule.kt` |
| Auth/tenant headers, 401 handling | `data/remote/NetworkInterceptor.kt`, `data/remote/SessionCacheBootstrap.kt`, `data/local/SessionEvents.kt` |
| Token encryption + plaintext snapshot | `data/local/TokenCipher.kt`, `data/local/PreferencesManager.kt:243-272` |
| Offline cache (not user-scoped) | `data/local/OfflineCache.kt` |
| Logout teardown (complete) vs 401 teardown (partial) | `data/repository/AuthRepository.kt:665-700`, `NetworkInterceptor.kt:119-124` |
| Booking submit (no guard) | `ui/screens/booking/BookingViewModel.kt:1117-1185`, `ui/screens/booking/BookingsScreen.kt:4071-4080` |
| Booking rules, slot revalidation, clinic binding | `BookingViewModel.kt:820-870, 1130-1195, 1298-1312` |
| Payment WebView + completion heuristic | `ui/screens/payment/PaymentScreen.kt:470-640`, `ui/screens/petshop/PetShopPaymentWebView.kt:70-250` |
| Turnstile WebView / JS bridge / lint error | `ui/components/TurnstileBox.kt:125-310` |
| Medication alarms and receiver | `service/MedicationReminderScheduler.kt`, `service/MedicationReminderReceiver.kt` |
| Deep-link routing (drops medication extra) | `MainActivity.kt:88-200` |
| Notification privacy | `service/PetHealFirebaseService.kt:168-250` |
| Biometric gate (single screen) | `ui/screens/medicalrecord/MedicalRecordsScreen.kt:171-195`, `ui/screens/settings/PrivacySecurityScreen.kt:325-345` |
| Design tokens vs. reality | `ui/theme/DesignTokens.kt`, `ui/theme/Brand.kt`, `ui/theme/Color.kt`, `ui/theme/Type.kt` |
| Bottom nav truncation | `ui/components/PetHealBottomNav.kt:259-268` |
| Category rail fixed width | `ui/screens/discovery/ClinicDiscoveryScreen.kt:450-475` |
| God screens | `BookingsScreen.kt` (4,262), `PetsScreen.kt` (3,251), `MedicalRecordsScreen.kt` (2,897) |
| Server-side payment/clinic authority | `PetHeal_Backend/app/Http/Controllers/Api/PaymentController.php:160-260`, `BookingController.php:235-420` |
| Lint report (fresh) | `app/build/intermediates/lint_intermediate_text_report/debug/lintReportDebug/lint-results-debug.txt` |
| Test results (fresh) | `app/build/test-results/testDebugUnitTest/*.xml` |

## A.2 Measurement log (on-device, quoted in findings)

- Device: **Infinix X6855**, Android 16 (SDK 36), 1080×2436 px, 440 dpi.
- Font scale 1.00 baseline; re-tested at **1.30**:
  - `Profil` nav label bounds `[962,2201][1002,2254]` → 40 px wide, ellipsised on a 1080 px screen.
  - `Rekam Medis` label bounds `[654,2201][916,2254]`; gap to `Profil` = 46 px, zero visual gutter.
  - Home heading `Jadwal terdekat` renders at y≈2317 (below the nav pill at 2254, inside the system gesture area).
- Landscape: header occupies ≈45% of viewport height; floating nav overlaps the setup card; content region largely empty.
- Deep link `petheal://open/booking/999999`: error state without app bar + duplicate error string in snackbar.

## A.3 What this audit did not change

No application source, resource, asset, database, or preference was modified. Device settings touched for testing (font scale, auto-rotate, user rotation) were restored to their original values (`font_scale=1.0`, `accelerometer_rotation=1`). No destructive security testing was performed and no production data was submitted.

## A.4 Suggested next step

Execute **P0 only** (six tasks in §K) as a single focused change set, with the three acceptance tests described there, then re-run `./gradlew lintDebug testDebugUnitTest assembleDebug` and this audit's §F/§D checks. If you want, the next iteration can produce the exact patches for K1–K6 plus the missing UI tests for the booking and medical-record journeys.
