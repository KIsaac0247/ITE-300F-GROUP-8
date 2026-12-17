# Project Implementation Changelog

Track every feature or schema addition made during prototype development here so the final Software Engineering project report stays 100% synchronized with the codebase.

## [v1.0.0] - Initial Full-Stack Prototype
- Created MySQL 8.0 relational schema (`users`, `hostels`, `rooms`, `bookings`, `payments`, `maintenance_tickets`, `audit_logs`).
- Added `CHECK (available_beds >= 0 AND available_beds <= capacity)` constraint on `rooms`.
- Implemented `BookingService` with `SELECT ... FOR UPDATE` row locking and automatic 24-hour hold expiration.
- Implemented `PaystackAdapter` (`PaymentGatewayInterface`) with both live Paystack Sandbox API support and a built-in offline checkout simulator (`payment/sandbox_checkout.php`).
- Implemented `SmsAndAuditObserver` logging SMS notifications to `docs/sms_outbox.log` and database audit events to `audit_logs`.
- Built Student, Hostel Porter, and Administrator interfaces plus `tests/BookingServiceTest.php`.

## [v1.1.0] - Mandatory Pre-Registration Rules, Terms & Simple Demo Access
- Added `terms_accepted_at DATETIME NULL` column to `users` in `database.sql` and recorded `TERMS_ACCEPTED` events in `audit_logs`.
- Created `includes/rules_content.php` and public `rules.php` page detailing Official Hostel Rules, Regulations, Resident Do's, and Resident Don'ts.
- Embedded a scrollable Terms & Conditions panel and a mandatory acceptance checkbox (`agree_terms`) directly in `index.php` prior to student account creation (enforced both client-side and server-side), automatically signing the student in upon acceptance so they can proceed directly to room selection.
- Added a porter lodge verification acknowledgment checkbox on `porter/dashboard.php` prior to student check-in.
- Standardized local database access with `hostel_user` (`HostelPass2026!`) and simplified all demo login passwords to `123456` (with `admin` as the Administrator username).
- Kept all new UI styles inside the single central `assets/css/style.css` stylesheet.

## [v1.2.0] - Standardized Staff Usernames, Student E-mail Field & Syntax Fix
- Updated demo login identifiers in `database.sql` and `index.php`: `Hosteladmin` (Administrator), `Hostelporterm` (Male Hostel Porter), `Hostelporterf` (Female Hostel Porter), and Student Index Numbers (`522104001`, `522104002`, `522104003`), all sharing the single demo password `123456`.
- Updated the registration form email label from `University Email` to `Student E-mail`.
- Fixed string quote escaping on the server-side Terms & Conditions validation error message in `index.php`.

## [v1.3.0] - Mixed-Gender Hostels with Single-Sex Floors, Wings & Shared Rooms
- Updated `hostels.gender_type` to support `Mixed` (as well as `M` and `F`) so hostels can accommodate both male and female students across segregated floors, sides, and wings.
- Added `floor_wing` (e.g., `First Floor - Left Side (Male)`, `Second Floor - Female Wing`) and `room_gender ENUM('M', 'F')` columns to `rooms` in `database.sql` so every multi-bed or single room is strictly single-sex.
- Updated `BookingService::getAvailableRoomsForStudent()` and `BookingService::reserveBed()` to enforce `r.room_gender = student.gender` across all hostels, preventing mixed-sex room sharing while allowing students of both genders to reside in separate wings/floors of the same hostel.
- Updated Administrator Room Creation (`admin/dashboard.php`), Student Room Search (`student/rooms.php`), Dashboard, Clearance Slip, Porter Lodge, Rules & Regulations (`includes/rules_content.php`), and PHPUnit tests (`tests/BookingServiceTest.php`).

## [v1.4.0] - Simplified Room Naming, Single-Sex Room Policy, Facility Packages & School Porter Appointment
- Removed `floor_wing` naming clutter so rooms use clean room numbers (`OW-101`, `AT-01`, etc.) while enforcing strict single-sex room occupancy (`room_gender = 'M'` or `'F'`) inside both Mixed and Single-Sex hostels.
- Updated Administrator Hostel Creation (`admin/dashboard.php`) with an Accommodation Structure selector (`Mixed` vs `Single Sex`) that dynamically reveals a `Males Only` / `Females Only` dropdown when `Single Sex` is chosen.
- Added an Administrator form on `admin/dashboard.php` to appoint/register official School Hostel Porters directly before assigning them to hostels.
- Renamed "Bed Capacity" to **Room Capacity** across the interface (`1 in a Room`, `2 in a Room`, `3 in a Room`, `4 in a Room`) and added `room_facilities` covering:
  1. Fully Packed / Self-Contained Executive (Fridge, TV Set, Toilet & Bath, Private Porch — No Sharing)
  2. Self-Contained Plus (Toilet & Bath, Private Porch — No TV/Fridge)
  3. En-Suite Standard (Toilet & Bath Only — Shared Kitchen/Porch)
  4. Standard Room (Shared Washroom & Shared Kitchen/Porch)
- Updated Rules & Regulations (`includes/rules_content.php`) to reflect mixed-gender hostels where opposite-sex rooms may sit adjacent/opposite and share common washrooms/kitchens while every individual room remains strictly single-sex.

## [v1.5.0] - Anti-Fraud Maintenance Evidence & Cost Approval + Paystack Split Settlement Ledger
- Added anti-fraud maintenance verification workflow in `porter/dashboard.php` and `admin/dashboard.php`:
  - Hostel Porters must upload live photo (`JPG`, `PNG`, `WEBP`) or short video (`MP4`, `WEBM`, `MOV`) evidence to `uploads/evidence/` alongside itemized `materials_used`, `material_cost`, and `service_cost` (`total_cost = material_cost + service_cost`).
  - Tickets move to `Pending_Verification` and cannot be marked `Resolved` until Management conducts physical room inspection, inspects the attached media, and sets `approval_status = 'Approved_Dispatched'`.
- Added Paystack Split Settlement & Hostel Ownership routing (`University_Owned` vs `Private_Affiliated`, `owner_name`, `paystack_subaccount`, `commission_rate`) to `hostels` and `payments`.
- Added an executive **Hostel Financial & Maintenance Decision Ledger** on `admin/dashboard.php` showing Gross Paid, School Commission Retained, Owner/Landlord Net Payout, Approved Maintenance Spend, and Net Hostel Balance per hostel.

## [v1.6.0] - Student Academic Profile on Dashboard & Instant Booking SMS Evidence
- Added `department` and `course` fields to the `users` table (`database.sql`), student self-registration form (`index.php`), session loader (`includes/bootstrap.php`), and printable Clearance Slip (`student/clearance_slip.php`).
- Added a **Student Profile & Contact Details** section directly on `student/dashboard.php` displaying Full Name, Index Number, Department, Course, Mobile Number, and E-mail Address.
- Updated `BookingService::reserveBed()` and `BookingService::verifyAndConfirmPayment()` so an automated SMS containing the **Booking Code**, **Hostel Name**, **Room Number**, **Fee**, and **Paystack Reference** is dispatched to the student's registered mobile number both upon reservation (`BOOKING_HOLD_CREATED`) and upon payment confirmation (`PAYMENT_CONFIRMED`) as verifiable registration evidence.

## [v1.7.0] - Plug-and-Play Arkesel Live SMS Integration with Offline-Safe Sandbox Fallback
- Added `SMS_MODE` (`'sandbox'` default), `ARKESEL_API_KEY`, and `SMS_SENDER_ID` constants in `config/config.php` so you can paste an Arkesel API key and enable live telecom SMS anytime without editing business logic.
- Upgraded `src/Observers/SmsAndAuditObserver.php` with Ghanaian phone number normalization (`024...` -> `23324...`), Arkesel v2 REST API `cURL` dispatch when `SMS_MODE === 'live'`, and automatic offline-safe fallback logging to `audit_logs` whenever running in `'sandbox'` mode or without internet access.

## [v1.8.0] - Targeted Hostel Notices, Cautions & Fee Adjustment Alerts
- Added `notices` table (`database.sql`) and `includes/notice_helper.php` enabling Admins and Hostel Porters to send targeted notices across four scopes: **All Students (`ALL`)**, **Specific Hostel (`HOSTEL`)**, **Specific Room (`ROOM`)**, or **Individual Student (`STUDENT`)**.
- Supports four notice categories (`Maintenance`, `Charges_Fees`, `Caution_Warning`, `General_Notice`), three priority levels (`Normal`, `Important`, `Urgent`), role-based access enforcement (Porters are scoped to their assigned hostels/rooms/residents), and optional SMS dispatch via `SmsAndAuditObserver`.
- Added the **Hostel Notices, Cautions & Maintenance Alerts** board directly on `student/dashboard.php` so students automatically see campus-wide updates, notices for their hostel, notices for their specific room, and private messages addressed to them.

## [v1.9.0] - Collapsible Admin Console, Sticky Header & Floating Quick Search Bar
- Made the top navigation bar sticky (`position: sticky; top: 0`) in `assets/css/style.css` so it stays fixed at the top while scrolling any page.
- De-cluttered `admin/dashboard.php` by wrapping major management panels into clean collapsible `<details>` cards (Maintenance Evidence Verification & Fund Dispatch, Hostel Financial & Maintenance Decision Ledger, Register New Hostel & Add Room, Send Targeted Notice, Recent Published Notices, and Appoint Porter & Audit Log) so they expand only when clicked.
- Added a **Send Notice / Caution** button inline beside **View Porter Lodge** in the Admin header bar that expands and scrolls straight to the notice composer, and removed "Paystack Split" wording from the Hostel Financial & Maintenance Decision Ledger heading.
- Added `api/quick_search.php` and a suspended bottom-right floating quick-search bar (`includes/footer.php`) across all logged-in interfaces for instant lookup of students (by name, index number, phone, or room/hostel) and rooms.

## [v1.10.0] - AAMUSTED Kumasi Campus Halls, Blocks & Streamlined Admin Top Actions
- Added `block_name` support to the `rooms` schema (`database.sql`) and seeded **AAMUSTED Kumasi Campus University-Owned Halls** at lower subsidized rates (**Opoku Ware II Hall** with **Block A**, **Block B**, **Block C**, and **Block D**; **Atwima Hall**; and **Autonomy Hall**) alongside **Private Affiliated Hostels** (**Atwima Premier Private Hostel** and **Queens & Kings Private Lodge**).
- Added **Accommodation Category** (`University Halls (Lower Rate)` vs. `Private Affiliated Hostels`) and **Select Hall / Hostel** dropdown filters on `student/rooms.php`, displaying the exact Block Name and Hall/Hostel type across student room selection, dashboard, clearance slip, porter lodge, and quick search.
- Eliminated redundancy on `admin/dashboard.php` by removing **Register New Hostel & Add Room** and **Send Targeted Notice** from the bottom accordion list and placing both directly in the top header bar beside **View Porter Lodge** (`Register Hall / Hostel & Room` and `Send Notice / Caution`), opening clean top drawers immediately on click.

## [v1.11.0] - Full Academic Year Billing, Semester 2 Pro-Rata Refund & Blacklist, Fee Revision Alerts & USTED Logo Letterheads
- **Full Academic Year Coverage (`2026/2027 Academic Year (Sem 1 & 2)`):** Updated `config/config.php`, `database.sql`, room listings, and receipts so student payments cover both Semester 1 and Semester 2.
- **Mid-Year Exit, Semester 2 Pro-Rata Refund & Index Number Blacklist:** Added `account_status` (`Active` / `Blacklisted`), `blacklist_reason`, and `Refunded_Exited` booking tracking. Administrators can process voluntary withdrawals or disciplinary expulsions from `admin/dashboard.php` (`Mid-Year Exit, Refund & Ban`), automatically calculating the pro-rata Semester 2 refund minus damage deductions, releasing the bed, and permanently barring blacklisted index numbers from logging in or registering at any USTED Hall or Affiliated Hostel.
- **Hall / Hostel Fee Revision & End-of-Year Resident Alerts:** Added `Revise Hall / Hostel Fees` in `admin/dashboard.php` so admins can update room rates (% or flat GHS) ahead of the next academic year and automatically broadcast an advance notice and SMS alert to all current residents in that hall or hostel.
- **USTED LOGO Branding & Official Letterheads:** Added `assets/images/` with auto-detection for `USTED LOGO` (`USTED LOGO.png`, `USTED LOGO.jpg`, `usted_logo.png`, or built-in `usted_logo.svg` crest), displaying the school logo in the top navigation bar, official printable Clearance Slip & Receipt (`student/clearance_slip.php`), and printable Official Letterhead Notices (`admin/notice_letter.php`).

## [v1.12.0] - Top Header Alignment, Wide Logo Display & Stacked Academic Year Badge
- **Wide Borderless School Logo (`A`):** Updated `.brand-logo-img` (`height: 54px; width: auto; max-width: 210px; background: transparent; padding: 0; border: none;`) so wide rectangular school logos with white backgrounds display crisply without white padding borders or miniaturization.
- **Right-Aligned Navigation Bar (`B`):** Aligned `.nav-links` to the far right (`margin-left: auto; justify-content: flex-end; white-space: nowrap;`) on desktop so `Rules & Terms`, role navigation links, the active user badge, and `Logout` sit neatly on the right side opposite the branding block.
- **Stacked Academic Year Pill (`C`):** Placed `.semester-pill` (`2026/2027 Academic Year (Sem 1 & 2)`) cleanly beneath `USTED — Kumasi Campus` inside `.brand-text-stack` so the left branding block and right navigation controls never wrap or collide.

## [v1.13.0] - High-Contrast White Logo Badge & Admin UI Academic Year Management
- **Crisp White Logo Badge (`.brand-logo-img`):** Restored a clean white container card (`background: #ffffff; padding: 6px 12px; border-radius: 6px; height: 56px; width: auto; max-width: 225px;`) around the wide USTED logo so dark navy/gold text on transparent or white-background logos stays sharp and readable against the `#1e3a5f` header.
- **Database-Driven Academic Year (`portal_settings` + `admin/dashboard.php`):** Moved the active Academic Year out of hardcoded `config/config.php` into MySQL (`portal_settings` via `getCurrentAcademicYear()`), adding an **Academic Year** button and drawer at the top of `admin/dashboard.php` so Administrators update the active session directly from the web interface.

## [v1.14.0] - Streamlined Room Filters & Compact Floating Search Pill
- **Removed Redundant Max Fee Filter (`student/rooms.php`):** Removed the `Max Fee (GHS)` input box because students already filter by **Accommodation Category** (`University Halls (Lower Rate)` vs. `Private Affiliated Hostels`), **Hall / Hostel**, and **Room Capacity** (`1–4 in a room`), while the **Academic Year Fee (GHS)** is clearly displayed in every row.
- **Compact Floating Search Bar (`assets/css/style.css`, `includes/footer.php`):** Slimmed the bottom-right quick-search pill down to a compact `225px` width (`Search room / hostel...`) so it never covers the green **Reserve Space** buttons on the right side of the room table, smoothly widening to `290px` only while typing.

## [v1.15.0] - Fixed Double Bullet/Numbering in Hostel Rules & Regulations
- Removed hardcoded `1.`–`7.` prefixes from `$rulesData['regulations']` in `includes/rules_content.php` and rendered the section using a clean ordered list (`<ol>`) in both `rules.php` and `index.php` so each rule displays a single sequential number without duplicate bullets.

## [v1.16.0] - Hall & Hostel Photo/Video Gallery Showcase & Level 100 In-Out-Out-Out Allocation Flow
- **Visual Hall & Hostel Showcase & Lightbox Tour (`hostel_media`, `student/rooms.php`, `admin/dashboard.php`):** Added `hostel_media` storage and upload controls inside `admin/dashboard.php` (`Register Hall / Hostel & Room` drawer) so Admins can upload exterior compound photos, room interiors, washroom/kitchen views, and MP4/WEBM video tours for every registered hall and affiliated hostel. Students see visual showcase cards and a **View Photos / Video Tour** popup lightbox before reserving.
- **Level 100 Admission Hall Assignment & In-Out-Out-Out Policy (`users.student_level`, `users.assigned_hall_id`, `index.php`, `student/dashboard.php`):** Added Academic Level (`Level 100` vs. `Level 200–400`) and Admission Letter Hall Assignment during student registration. Level 100 students see their assigned University Hall immediately upon login with remaining bed counts to pay early, while continuing Level 200+ students (and Level 100 students whose assigned hall fills up) are guided directly to accredited Private Affiliated Hostels with visual tours.

## [v1.17.0] - Active Navigation Highlighting & Continuing Student Open-Hall Flexibility
- **Active Header Tab Styling (`includes/header.php`, `assets/css/style.css`):** Added automatic `.active` detection on the top navigation bar (`Rules & Terms`, `Dashboard`, `Browse Rooms`, `Maintenance Issues`, `Porter Lodge`, `Admin Console`, `Login / Register`) styled as a high-contrast white pill button so the currently selected module is always unmistakable.
- **Level 200–400 Open-Hall & Affiliated Hostel Registration (`student/dashboard.php`, `student/rooms.php`):** Updated continuing-student guidance so Level 200+ students can register in any University Hall that has remaining free spaces (not restricted to their former Level 100 mother hall) as well as any Private Affiliated Hostel.

## [v1.18.0] - Official USTED Letterhead Update, Sem 1 & 2 De-Hosteling Refunds & Porter Check-In Compliance Ratio
- **Official University Name & Enlarged Letterhead Logo (`config/config.php`, `assets/css/style.css`):** Updated `UNIVERSITY_NAME` to `University of Skills Training and Entrepreneurial Development (USTED)` and enlarged `.letterhead-logo` (`height: 82px; width: auto; max-width: 260px;`) across official notice letters and clearance slips.
- **Semester 1 & Semester 2 Exceptional Refunds (`admin/dashboard.php`):** Generalized the de-hosteling and exit refund workflow so Administrators can issue approved pro-rata refunds in **Semester 1** (medical deferment, administrative re-allocation, or approved exceptional withdrawal) as well as **Semester 2**, while keeping disciplinary blacklisting for misconduct.
- **Porter Check-In Compliance Ratio & Exemption Warning System (`porter/dashboard.php`):** Added live Check-In Ratio KPI cards (`Checked_In` vs. `Confirmed`), direct 1-click **Verify & Check In** buttons in the bookings table, and a **Warn Unverified Only — Exempt Checked-In** action that dispatches caution alerts and SMS exclusively to paid students who have not yet reported to the Porter Lodge.

## [v1.19.0] - PHP Syntax Fix, Horizontal Institutional Letterhead & Natural Section Subtitles
- **Fixed PHP Parse Error (`admin/dashboard.php`):** Fixed unescaped double quotes around `$newYear` in `setFlash()` on line 54 using single-quoted concatenation (`'Active Academic Year updated to "' . $newYear . '" across the entire portal.'`).
- **Standard Horizontal School Letterhead (`admin/notice_letter.php`, `student/clearance_slip.php`, `assets/css/style.css`):** Aligned the wide USTED logo horizontally beside the school name, directorate, and contact details with proportional typography (`0.86rem` title, `0.76rem` department, `0.72rem` address line).
- **Concise Human-Written Section Subtitles:** Simplified verbose module preambles across `admin/dashboard.php`, `porter/dashboard.php`, `student/rooms.php`, and `rules.php` into plain, direct statements.

## [v1.20.0] - Fixed KPI Bar Position, Porter SQL Fix, Separate Registration Window & Natural Wording
- **Fixed Admin KPI Summary Bar Position (`admin/dashboard.php`):** Moved the 3 top financial summary boxes (`Total Gross Collected`, `School Commission Retained`, `Approved Maintenance Spend`) directly under the Admin header above all collapsible drawers so clicking **De-Hostel, Exit & Refund** or any other action button never pushes them down.
- **Non-Blocking Medical/Travel Refunds & Plain English Labels (`admin/dashboard.php`):** Reordered the exit reason dropdown so approved exits/refunds (medical, travel, deferment) default to **Do Not Block Student**, reserving index-number blocking strictly for misconduct/disciplinary removal, and simplified headings and preambles across all modules.
- **Fixed Porter Dashboard SQL Error & Admin Porter Roster (`porter/dashboard.php`):** Fixed `Unknown column 'h.porter_id'` on line 281 (`FROM hostels h {$whereHostel}`) and added a **Registered Hostel Porters & Assigned Halls / Hostels** overview when an Admin views the Porter Console while keeping Porters scoped strictly to their assigned facility.
- **Dedicated Registration Window (`index.php`, `register.php`):** Hid the inline registration form on `index.php` behind a **Register** button that opens `register.php` in a new window/tab and redirects back to `index.php` (Login) after account creation.

## [v1.21.0] - Clean Database & Fresh System Reset
- **Removed All Demo Records (`database.sql`, `uploads/hostel_media/`):** Cleared all pre-installed students, porters, halls, private hostels, rooms, sample gallery SVGs, bookings, payments, maintenance tickets, and notices so the database starts completely clean.
- **Single Initial Admin Account (`database.sql`, `index.php`):** Retained only the initial `Hosteladmin` (`123456`) administrator account so you can populate porters, halls/hostels, rooms, and student registrations from scratch to test every workflow end-to-end.

## [v1.22.0] - Audit Log Fix, Responsive Navbar, Sequential Grid Gallery, Password Reset & Porter/Student Directory
- **Fixed `SQLSTATE[22001]` Audit Log Truncation (`database.sql`, `SmsAndAuditObserver.php`, `BookingService.php`):** Widened `audit_logs.details` from `VARCHAR(255)` to `TEXT` (with automatic `ALTER TABLE` self-healing on existing databases) and included `r.block_name` in `reserveBed()` so full SMS dispatch logs never overflow.
- **Responsive Top Navigation (`includes/header.php`, `assets/css/style.css`):** Compacted logo/nav spacing and truncated long user badges with ellipsis so the **Logout** button always stays fully visible without horizontal scrolling.
- **Sequential Grid Showcase Gallery (`student/rooms.php`, `assets/css/style.css`):** Arranged hall and hostel cards in a compact multi-column grid with automatic 3.5-second sequential photo transitions and previous/next controls.
- **Credential-Verified Password Reset (`forgot_password.php`, `index.php`):** Added **Forgot Password? Reset Password** requiring Index Number/Username, Registered E-mail, and Phone Number verification before setting a new password.
- **Student Porter Contact Card (`student/dashboard.php`):** Added a dedicated **My Hall / Hostel Porter Contact** card with porter name, phone, email, one-tap Call, SMS, and issue reporting links.
- **Admin Hall/Hostel Student Directory & Porter Gender Summary (`admin/dashboard.php`, `porter/dashboard.php`):** Added grouped student rosters per hall/hostel with Male/Female/Total counts on Admin Console, and Registered Students Total, Male, and Female stat cards plus roster on Porter Dashboard.

## [v1.23.0] - Non-Refundable Hall/Hostel Fee Policy & Private Hostel Manager Letter Refund Rule
- **Updated Hostel Rules & Regulations (`includes/rules_content.php`):** Documented that accommodation fees paid to either University Halls or Private Affiliated Hostels are non-refundable, beds remain reserved until the end of the academic year, and residents can be sacked (dismissed) for bad misconduct—with University Hall sacking carrying zero refund and Private Affiliated Hostel sacking eligible for a months-spent pro-rata refund only upon a formal written letter from the Private Hostel Manager to the school.
- **Enforced Policy in Admin Exit & De-Hosteling (`admin/dashboard.php`, `database.sql`):** Updated `process_student_exit` and the live calculator so University Hall sackings and voluntary exits enforce `GHS 0.00` refund, while Private Affiliated Hostel sackings require the Hostel Manager's written letter reference (`manager_letter_ref`) and `months_spent` to calculate unspent months refunded.

## [v1.24.0] - Individual University Hall Accounts & Password Visibility Toggle
- **Individual University Hall Financial Accounts (`admin/dashboard.php`, `admin/hall_account.php`, `database.sql`):** Separated each University Hall (Opoku Ware II Hall, Atwima Hall, Autonomy Hall, and newly registered halls) into its own dedicated account card showing total hall fees paid, approved maintenance deductions, and net available hall balance, with a printable **Hall Financial Account Statement** for Hall Masters, Senior Tutors, and Hall Prefects.
- **Password Show / Hide Eye Toggle (`includes/footer.php`, `assets/css/style.css`):** Added an eye icon button at the right tip of every password input (`index.php`, `register.php`, `forgot_password.php`, `admin/dashboard.php`) so users can toggle between masked and visible text while typing.

## [v1.25.0] - Single Annual Fee Display & Collapsible Floating Search Icon
- **Single Fee vs. Range Display (`admin/dashboard.php`):** Displays a single figure (e.g. `GHS 2,500`) whenever all rooms in a hall or hostel share the same fee, only showing `min – max` when different room prices exist.
- **Compact Click-to-Open Search Icon (`includes/footer.php`, `assets/css/style.css`):** Minimized the bottom-right search bar into a small `42px` round search button so it never covers table items while scrolling, expanding into an input box on click and collapsing via `×`, `Esc`, or clicking outside.

## [v1.26.0] - Codebase Consolidation & Restored Engineering Artifacts
- **Consolidated Application Routing (`index.php`, `register.php`, `admin/statements.php`, `api/index.php`):** Merged `forgot_password.php` and `logout.php` into `index.php`, `rules.php` into `register.php?view=rules`, `admin/hall_account.php` and `admin/notice_letter.php` into `admin/statements.php`, and `api/rooms.php` + `api/quick_search.php` into `api/index.php` (reducing runtime files from 37 to 29 while preserving all features).
- **Retained Academic Engineering Artifacts (`CHANGELOG.md`, `tests/BookingServiceTest.php`):** Restored the full version changelog and unit test suite inside `hostel_portal/` to support Software Engineering semester project documentation and verification.

## [v1.27.0] - Compact Single-Viewport Login Card
- **Compact Portal Sign-In Layout (`index.php`, `assets/css/style.css`):** Reduced the login card width (`440px`), tightened vertical form spacing, placed **Sign In** and **New Student Register** side by side, and condensed the initial setup note so the top bar, login card, and footer all remain visible together on screen without scrolling.

## [v1.28.0] - Fixed Paystack Payment Confirmation `sprintf` Argument Mismatch
- **Payment Verification SMS Fix (`src/Services/BookingService.php`):** Added `r.block_name` to the payment verification query and passed all 6 arguments to `sprintf()` when formatting the confirmation SMS (`Block & Room: %s (%s)`), resolving the `"7 arguments are required, 6 given"` `ArgumentCountError` during Paystack callback verification.

## [v1.29.0] - Admin UI Paystack Gateway & Subaccount Configuration
- **Database-Driven Paystack Settings (`config/config.php`, `includes/bootstrap.php`, `src/Adapters/PaystackAdapter.php`, `database.sql`):** Added `getPortalSetting()` and `getPaystackConfig()` so the Paystack mode (`sandbox` vs. `live`), Public/Secret API keys, and central fallback subaccount are loaded dynamically from `portal_settings` rather than requiring source-code edits.
- **Admin Dashboard Paystack Settings Drawer (`admin/dashboard.php`):** Added a **Paystack Settings** quick-action drawer allowing the System Administrator to configure Paystack API keys, switch between Sandbox Simulator and Live API mode, and update any registered hall or private hostel's Settlement Subaccount Code and University Commission (%) directly from the web interface.

## [v1.30.0] - Bi-Directional Hall & Porter Assignment
- **Assign Hall During Porter Registration (`admin/dashboard.php`):** Added an optional **Assign Hall / Hostel** dropdown to the **Register a New Hostel Porter** form so if a hall already exists, the administrator can assign the porter immediately during registration (while keeping the existing **Assign School-Appointed Hostel Porter** selector when registering a new hall).
- **Assign / Reassign Porter to Existing Hall (`admin/dashboard.php`):** Added an **Assign / Reassign Porter to an Existing Hall or Hostel** form and live Hall-Porter assignment status table inside **5. Manage Porters & Activity Log** so halls created before a porter was registered can be linked at any time without database edits.
