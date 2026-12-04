# Decisions

**Language:** English · [Türkçe](DECISIONS.tr.md)

This file records the decisions we agreed on during development, together with their rationale.
Only approved decisions are marked "Accepted". Topics that were discussed but not decided yet are listed
under **Open topics** at the end. The Turkish version is `DECISIONS.tr.md`; both versions are updated together.

---

## D-01: Technology: Vue frontend, Laravel backend

**Status:** Accepted · 2026-11-28

**Decision:** The frontend is built with Vue, the backend with PHP/Laravel.

**Why:** The project owner has prior Laravel experience. Using a familiar framework reduces risk within a one-week timeline.

---

## D-02: No messages are sent to real people

**Status:** Accepted · 2026-11-28

**Decision:** Fake (seeded) users and a mock sending service are used.

**Why:** No SMS or email may reach real people during development or demos.

---

## D-03: The LLM integration runs and is tested without an API key

**Status:** Accepted · 2026-11-28

**Decision:** Development and tests run without a real API key, using a mock LLM.

**Why:** Case requirement. It also avoids depending on a key and on API costs during development.

---

## D-04: Segment rules use a general (dynamic) structure

**Status:** Accepted · 2026-11-28

**Decision:** The rule structure is not designed around the sample briefs. Different audience definitions must be
expressible with the same structure, for example "made no purchase in the last 30 days" and "added a product to the
cart but did not buy it afterwards". The rule Claude produces is validated in the backend and is never executed directly as SQL.

**Why:** The marketing team can send very different briefs. The system must not work only for known examples.

**Note:** Details of the rule format are in D-29.

---

## D-05: The segment rule can be edited manually

**Status:** Accepted · 2026-11-28

**Decision:** The marketer can change the segment rule produced by Claude in the UI.

**Why:** The rule may change depending on the kind of campaign the marketing team prepares, or as an on-the-spot decision.

---

## D-06: The marketer selects the channels; the LLM generates content only for those channels

**Status:** Accepted · 2026-11-28

**Decision:** A campaign can be sent via SMS only, email only, or both. Channels are selected before content
generation. Claude only writes texts for the selected channel(s).

**Why:** Running the LLM for a channel that will not be used means unnecessary cost and waiting time.

---

## D-07: Character limits are checked after personalization

**Status:** Accepted · 2026-11-28

**Decision:**
- While the marketer edits the text, a preview with a sample recipient and the character count are shown.
- At approval, the personalized text is checked for every user who will receive the SMS.
- If any of them exceeds the limit, approval is blocked and a clear message is shown, for example:
  > "Bu SMS, kişiselleştirme sonrası 8 alıcıda 160 karakteri aşıyor. En uzun mesaj 167 karakter. Metni en az 7 karakter kısaltın."
  >
  > ("After personalization, this SMS exceeds 160 characters for 8 recipients. The longest message is 167 characters. Shorten the text by at least 7 characters.")
- The same check and the same message format apply to the email subject, with its 80-character limit.

**Why:** Once variables such as first and last name are filled in, some recipients can exceed the limit even if the template itself is under it.

---

## D-08: A campaign can be split into multiple sends within 24 hours

**Status:** Accepted · 2026-11-28

**Decision:** The marketer can send the same campaign as multiple scheduled sends within 24 hours (for example every
8 hours). The marketer sets the interval. Each send has different content. Texts and recipients are set before the sends start.

**Why:** A campaign may need several reminders. Because of the "the same message never reaches the same person twice"
rule, each send must have different content.

**Note:** Recipient list in D-19, skipping purchasers in D-20 and D-27, scheduling in D-21, D-22, D-25 and D-26.

---

## D-09: Email body is HTML and may contain images and links

**Status:** Accepted · 2026-11-28

**Decision:** Email is sent as HTML. It may contain images and clickable links. For example, the image of a product
the recipient added to the cart but did not order can be included.

**Why:** It is more eye-catching and more effective at guiding the user.

**Note:** How the HTML is produced is in D-32.

---

## D-10: Delivery and run model

**Status:** Accepted · 2026-11-28

**Decision:**
- The whole system, including the frontend, seed and mock provider, starts with `docker compose up`.
- Tests run with `make test`.
- `README.md`: setup, short architecture overview, commands that actually work and current features. Missing pieces are stated explicitly.
- `DECISIONS.md`: only agreed decisions and their rationale. Kept up to date throughout development.

**Why:** Case delivery requirement.

---

## D-11: Database: PostgreSQL

**Status:** Accepted · 2026-11-28

**Decision:** The application database is PostgreSQL.

**Why:** Segment rules and content can be stored and queried as JSONB. Rows can be inserted without creating
duplicates (`ON CONFLICT`), and conditional counting (`FILTER`) and partial unique indexes are supported.
MySQL would also work, but its JSON and partial index support is weaker.

---

## D-12: Queue: Redis + Laravel Horizon

**Status:** Accepted · 2026-11-28 · Revised 2026-11-30 (default limit 50 per channel, even spacing, D-84)

**Decision:** Messages are processed through Redis queues, one queue per channel. Workers are managed with Horizon.
The limit of at most 100 messages per second per channel is enforced with a Redis-based rate limiter that spaces
sends evenly. The limit is shared by all campaigns and configurable; its default is 50 messages per second per
channel, 100 in total (D-84).

**Why:** Laravel's Redis-based rate limiter provides the 100-per-second limit out of the box. Horizon provides a queue
monitoring screen. A database queue is weaker at high volume and for rate limiting.

---

## D-13: LLM output is streamed to the screen via SSE

**Status:** Accepted · 2026-11-28

**Decision:** Generated SMS and email content is streamed from the backend to the browser with Server-Sent Events.

**Why:** The stream is one-directional (server to browser) and runs over plain HTTP. WebSockets need a separate server, which is too much for this.

---

## D-14: The dashboard updates by polling every second

**Status:** Accepted · 2026-11-28

**Decision:** The delivery dashboard updates by querying the status once per second.

**Why:** Fewest moving parts and no dropped-connection issues. Grouped counts over tens of thousands of rows are fast.
Live push can be added later if needed.

---

## D-15: Scheduling is kept in the database

**Status:** Accepted · 2026-11-28

**Decision:** Send times are stored in the database. A scheduler periodically queues the ones that are due.

**Why:** Cancelling and rescheduling are easy, the plan survives a Redis restart, and it is visible on the dashboard.
Delayed queue jobs cannot be cancelled and are not visible.

---

## D-16: Tests run against a real PostgreSQL

**Status:** Accepted · 2026-11-28

**Decision:** Backend tests run on a separate PostgreSQL test database; SQLite is not used.

**Why:** PostgreSQL-specific queries will be used. Tests could pass on SQLite and break on the real database.

---

## D-17: A single docker compose file

**Status:** Accepted · 2026-11-28

**Decision:** A single compose file is used. An `init` service installs dependencies, runs migrations and seeds the
database if it is empty. Then app, worker, scheduler, frontend, postgres and redis start. Source code is mounted into
the containers; `vendor` and `node_modules` live in Docker volumes.

**Why:** The developer's machine and the reviewer's machine get the same environment. The volumes largely solve slow
file sharing on Windows.

---

## D-18: Retries and preventing the same message from being sent twice

**Status:** Accepted · 2026-11-28 (approved together with the technical choices) · Revised 2026-11-30 (a 5xx or a
timeout is uncertain, not transient, D-83)

**Decision:** Four layers protect against duplicate sends:
1. One row per message: a unique constraint on campaign, send, customer and channel.
2. Atomic claim: a worker takes a message with a single `UPDATE`, only if its status allows it. If nothing is updated, the job ends without doing anything.
3. The message ID is sent to the provider as an idempotency key. When the mock provider sees the same key a second time, it does not send again and returns the first result.
4. The approval endpoint is idempotent through a status check and a row lock.

Retries depend on the error type:

| Case | What happens |
|---|---|
| Not sent (no connection, 503) | Retry with the same key, with increasing, slightly randomized waits (≈5 s, 20 s, 1 min, 3 min, 10 min). At most 5 attempts |
| Uncertain (500, 502, 504, timeout while waiting for the answer) | The provider may have taken the message. The next attempt first asks the provider whether it has it (D-83): if so, it counts as sent and is not sent again; if not, or if the provider cannot say, it is sent again with the same key. Same waits and attempt limit as above; if attempts run out, it becomes `failed` with "uncertain" as the reason |
| Rate limit (429) | Wait for `Retry-After`; this does not count as an attempt |
| Permanent error (invalid number or email) | No retry; the message becomes `failed` |
| Worker crashed, message stuck in `sending` | A scheduled cleanup job requeues the message after a set time |

The attempt count is kept in the database. Messages that ran out of attempts can be retried from the dashboard.

**Why:** Retrying must be safe even when "the message was sent but the response timed out". In Laravel, jobs released
by the rate limiter also consume attempts, so we track the attempt count ourselves.

---

## D-19: The recipient list is fixed across multiple sends

**Status:** Accepted · 2026-11-28

**Decision:** All sends of a campaign go to the same recipient list, determined at approval.

**Why:** The marketer sets texts and recipients before the sends start (D-08).

---

## D-20: Users who purchased are removed from later sends and the marketer is notified

**Status:** Accepted · 2026-11-28

**Decision:** Before every send after the first, recipients are checked again. A user who bought the product in the
meantime does not get the next message. The marketer is notified, for example: "During send 2, X users were not
messaged because they bought the products."

**Why:** Sending a reminder to someone who already bought is unnecessary and a bad experience.

**Note:** Mechanism in D-27, definition of "purchased" in D-28.

---

## D-21: Send scheduling modes

**Status:** Accepted · 2026-11-28

**Decision:** The marketer picks one of these modes for the campaign:
- **Immediate:** starts right after approval.
- **Scheduled:** starts at a future date and time.
- **By usage hours:** each user is messaged during the hours they use their phone most.

Users' phone usage hours exist in the database as dummy data. The marketer freely sets the interval between sends.

**Why:** A message sent when the user looks at their phone is more likely to be seen. The choice is left to the
marketer depending on the type of campaign.

**Note:** How the planner works is in D-25.

---

## D-22: No sends during the night

**Status:** Accepted · 2026-11-28

**Decision:** Send times must not fall into hours when users are asleep. Nothing is sent at night; this is achieved
either with a daytime window or with users' phone usage habits.

**Why:** A notification sent at night may go unseen and disturbs the user.

**Note:** The quiet-hours default is in D-25, the conflict with the 24-hour limit in D-26.

---

## D-23: Products in the email

**Status:** Accepted · 2026-11-28

**Decision:** The email shows 3 of the products the recipient left in the cart without buying. If there are more
than 3, the rest are indicated with a blurred "+N products" card. For now, at most 10 products are considered.

**Why:** Showing the product visually draws attention and guides the user. The blurred card shows there are more
products in the cart without cluttering the email.

**Note:** For now a sample image is used for the "+N products" card (D-35).

**Built (2026-12-04):**
- The products are those added to the cart and not bought afterwards, within the segment's interest window and product
  filters (the same reading as the link, D-79), the latest first. When the link opens a product, that product leads the
  list. Approval stores up to ten in `campaign_recipients.product_ids` (D-41).
- The email shows the first three with image, name and price, each opening its product page; the link is built by the
  backend (D-32). The rest are counted on an orange "+N ürün daha" card without an image, as the blurred image is still
  postponed (D-35). Cards are centered: side by side, centered as a group, fitting a 600 px email and a phone.
- The email template is now `email-v3` (D-41).
- **Changed (2026-12-04):** the cards show the campaign's offer (D-92); the template is now `email-v4`.

---

## D-24: Clicks are counted; campaign performance is tracked on the dashboard

**Status:** Accepted · 2026-11-28

**Decision:** Clicks on links in messages are recorded. The marketer tracks campaign performance on the dashboard.

**Why:** The marketer must be able to see which campaign and which send worked.

**Note:** The tracking mechanism and the metrics are in D-47.

---

## D-25: A separate send time for each recipient

**Status:** Accepted · 2026-11-28

**Decision:**
- The planner computes a separate send time for every message of every recipient. The 1st message goes out at the
  first suitable moment after the start. Later messages go out at the first suitable moment that is at least the
  configured interval after that person's previous message.
- What counts as a "suitable moment" depends on the mode:
  - Immediate / Scheduled: outside quiet hours. The default is 22:00–09:00; the marketer can change it.
  - By usage hours: the person's 3 most active hour slots that fall outside quiet hours. For people without usage data, daytime hours.
- Each message's send time is stored in the database. The scheduler queues due messages every few seconds.
- Before approval a plan preview is shown: how each send is distributed over the hours, how many people were shifted
  because they fell into quiet hours, and the total duration.
- In the seed data each user gets a phone usage profile (patterns such as morning, midday, evening and night owl, with
  some randomness). Everyone is in Turkey's time zone.

**Why:** Quiet hours and usage hours differ from person to person, so a single send time is not enough. The planner
is a function that only computes times from its inputs, so it is easy to test.

---

## D-26: A warning is shown if the total duration exceeds 24 hours

**Status:** Accepted · 2026-11-28

**Decision:** If shifting around quiet hours pushes the campaign's total duration past 24 hours, messages are not
skipped. A warning is shown in the preview and the marketer decides what to do (for example, shortens the interval).

**Why:** Silently skipping messages reduces reach. The decision belongs to the campaign owner.

---

## D-27: Skipping purchasers: mechanism

**Status:** Accepted · 2026-11-28

**Decision:**
- Right before the 2nd and later messages are sent, the system checks whether the person made a purchase. If so, the message is skipped.
- A notice is shown on the send's card on the dashboard, for example: "Send 2: 37 users skipped because they bought
  the product." It is also shown live before the send starts: "37 people have bought so far; they will be skipped in the next send."
- A purchase made within 48 hours after receiving a message is attributed to the last message the person received (send and channel).
- The check must fit the campaign type. The system is not designed only for unpurchased-product campaigns.

**Why:** A reminder must not reach someone who already bought. The same data is used to measure campaign performance.

**Note:** The check per campaign type is in D-37 (campaign goal).

---

## D-28: Campaign products are derived from user behavior

**Status:** Accepted · 2026-11-28

**Decision:** Campaigns can be built from data derived from products the user previously added to the cart or viewed.
In such a campaign, "purchased" means the person bought one of these products.

**Why:** To show personalized products and to measure conversion at product level.

---

## D-29: Segment rule structure and field catalog

**Status:** Accepted · 2026-11-28

**Decision:**
- A rule is a tree made of `all` / `any` / `not` groups and three condition types:
  - `attribute`: a customer field (e.g. city = İstanbul).
  - `event`: whether a behavior happened, how often, or its total amount; filters can be applied (e.g. no purchase in the last 30 days).
  - `sequence`: event B did not happen after event A (e.g. added a product to the cart but did not buy it afterwards).
- The **field catalog** defines what can be queried: fields, event types, filters and allowed operators.
  Adding a field means adding a catalog entry; adding a condition type means writing a single class.
- Limits: at most 3 levels of nested groups, at most 20 conditions, a time window of at most 365 days.
- Communication consent is not part of the rule; the backend applies it separately for each channel.
- A manually edited rule goes through the same validation as one produced by Claude. The editor is driven by the
  catalog and the audience count updates live.

**Why:** Express different briefs with a single structure (D-04). Keep LLM output in a limited, verifiable structure
before it turns into SQL. Since consent is outside the rule, nothing written in a brief can bypass the consent check.

---

## D-30: Structure of LLM calls

**Status:** Accepted · 2026-11-28

**Decision:** A separate LLM call is made for each channel. All send texts for a channel are generated in a single
call. The backend checks that the texts are not identical to each other.

**Why:** No call is made for an unselected channel, each channel gets its own prompt and schema, and a single channel
can be regenerated. A model that sees all texts together writes genuinely different ones.

---

## D-31: A single personalization code path

**Status:** Accepted · 2026-11-28

**Decision:** Preview, approval check and sending use the same personalization code. In the editor, "the recipient
with the longest name" can be chosen as the sample recipient.

**Why:** The preview, the approval check and the sent text are produced by the same code. Limit problems become visible before approval.

**Note:** The product selection is fixed at approval, while names are read from current data at send time (D-41).
If a name changes between approval and sending, the sent text may differ from the preview; that is why the final
text is re-checked right before sending.

---

## D-32: Email HTML is produced from a backend template

**Status:** Accepted · 2026-11-28 · Revised 2026-11-29 (links are built by the backend, D-79)

**Decision:**
- Claude does not write HTML. It produces fields such as subject, preheader, headline, paragraphs and button text as
  JSON. The backend builds the HTML from its own template.
- The product block comes from the recipient's own data. Claude only decides whether to use the block and writes its intro sentence.
- Claude does not invent links. The backend builds each recipient's link from the campaign's link target (D-79); only
  a custom link is typed by the marketer, once per campaign, and it must be on an allowed host.
- Product images are generated during seeding and served by the backend.
- Every variable has a defined behavior when it has no value (for example, the product block is hidden if there are no products).

**Why:** A consistent design that does not break in email clients. No risk of scripts or broken HTML coming from the
LLM. Fields can be edited and validated one by one. The demo does not depend on an external service.

---

## D-33: Behavior simulator

**Status:** Accepted · 2026-11-28

**Decision:** A simulator is added as part of the mock environment. It generates delayed clicks on some of the
delivered messages and purchases for some of the people who click. Rates are configurable and fixed in tests.
Links in the mock inbox can also be clicked manually; those clicks go through the real tracking path.

**Why:** Fake users do not click or buy on their own. Without a simulator, the performance screen and the skipping of
purchasers would not be visible in the demo.

---

## D-34: Time acceleration for demos

**Status:** Accepted · 2026-11-28

**Decision:** A `DEMO_TIME_SCALE` setting is added. In compose it is 60 (1 hour on the campaign calendar takes
1 minute in real time); in real use it is 1. The plan is computed on the campaign calendar and compressed into real
time by this factor. An acceleration label is shown on screen.

**Why:** A campaign that spans hours can be shown in a demo without waiting. The rest of the code keeps working with the real clock.

---

## D-35: The "+N products" image is postponed

**Status:** Accepted · 2026-11-28

**Decision:** A sample image is used for now. Producing the real blurred image will be handled later.

**Why:** Not urgent; avoids delaying the MVP.

---

## D-36: MVP first

**Status:** Accepted · 2026-11-28

**Decision:** First, the case's functional requirements are made to work end to end (MVP). The features added later
(multiple sends, scheduling modes, product block, skipping purchasers, click tracking, simulator) come after the MVP.
The data model is designed from the start to support these features.

**Why:** The delivery timeline is one week. The mandatory requirements are secured first; since the data model is
right from the start, later features do not require large changes.

---

## D-37: Campaign goal and product source

**Status:** Accepted · 2026-11-28

**Decision:** A campaign has two settings. Claude proposes them from the brief together with the segment rule, the
marketer can change them, and the backend validates them against the catalog.
- **Product source:** whether the campaign has personalized products and where they come from. Options: left in
  cart, viewed but not bought, no products. At most 10 products are considered per recipient (D-23); the selection
  is fixed at approval (D-41).
- **Goal:** what the campaign aims for. It is used both to decide who is removed from later sends and to measure conversion.

| Campaign type | Product source | Goal | Removed from later sends |
|---|---|---|---|
| Cart reminder | left in cart | buy one of the campaign products | people who bought a product from their cart |
| Viewed-product reminder | viewed but not bought | buy one of the campaign products | people who bought a product they viewed |
| General discount / win-back | none | any purchase | people who bought anything |
| Category campaign | none | purchase from that category | people who bought from that category |
| Informational (announcement, shipping, etc.) | none | no goal | nobody |

The notice shown to the marketer is also worded by goal, for example: "Send 2: 37 users skipped because they reached
the goal (bought a campaign product)."

**Why:** Campaigns are not only about unpurchased products (D-27). Who is skipped and how conversion is counted must
depend on the campaign type.

---

## D-38: The fake LLM plugs in at the lowest layer

**Status:** Accepted · 2026-11-28

**Decision:** The fake LLM plugs in at the level of the LLM access interface (`LlmClient`). The generation,
validation, repair and streaming code above it runs unchanged in tests. Only the request to Claude is faked.

**Why:** Tests verify the behavior of the real code. The fake layer contains no business logic.

---

## D-39: The schema given to Claude and the backend validation come from the same JSON Schema

**Status:** Accepted · 2026-11-28 · Revised 2026-11-29 (structured outputs instead of a tool schema, D-71)

**Decision:** The JSON Schema given to Claude as its structured output schema and the backend's structural validation
come from the same file. Semantic checks, such as whether a field really exists or whether an operator fits, are done
separately against the catalog.

**Why:** The structure described to Claude and the structure the backend expects can never diverge.

---

## D-40: If validation fails, Claude tries to fix it once

**Status:** Accepted · 2026-11-28

**Decision:** Validation errors are sent back to Claude and it is asked to fix them once. If the second attempt also
fails, the errors are highlighted on screen and the marketer fixes them.

**Why:** Most errors (for example, a text that is too long) are easily fixed by Claude. Unlimited retries create cost and waiting.

---

## D-41: Message text is not stored; the recipient list and product selection are fixed at approval

**Status:** Accepted · 2026-11-28 (revised to option C)

**Decision:**
- Message text is prepared at send time and is not stored in the application database.
- At approval, one row per person per campaign is written to `campaign_recipients`: the recipient and the IDs of the
  campaign products selected for that person (at most 10). Names are not copied; they are read from `customers` at send time.
- The delivery record (`deliveries`) holds only the status, attempt information and references: content version and recipient.
- At send time the text is produced with the fixed products and the current name. It therefore gives the same result
  as the approval check, and a retry sends the same text.
- Right before sending, the final text goes through the limit check again. If it exceeds the limit, it is not truncated
  or altered; it is not sent and is reported with its reason (rule 5). This only happens if a name changed or because of a bug.
- The goal check (D-37) uses the fixed product list.
- The content record stores the template version, so it is known which template version produced a message even if the template code changes later.
- Because the mock provider imitates an external provider, it keeps the messages it receives in its own table (for
  the inbox and idempotency). The application database does not use this table.

**Why:** The database does not fill up with duplicate records; neither texts nor names are copied. The product list is
not stored in any table as such — it is computed from events — so saving it is not a copy but a record of the
selection made at approval. Approved messages do not drop out later on their own, and the goal check relies on a fixed product list.

**Alternatives considered:**
- A: Store the text of every message. An exact record, but about 400 MB of raw HTML for 20k customers, and the template repeats in every email.
- B: Store only the content reference and produce everything from current data at send time. Least storage, but since
  the product list changes over time, approved messages may fail at send time and the goal check becomes ambiguous.

**Impact:** If a customer's name changes between approval and sending, the sent text may differ from the preview; the final check catches limit problems.

---

## D-42: Retries run through the scheduling table

**Status:** Accepted · 2026-11-28

**Decision:** On a transient error the message moves to `retry_wait` and its send time is pushed forward by the wait
time. The dispatcher queues it again when it is due. Laravel's own retry mechanism is not used.

**Why:** One mechanism for scheduling and retries. Pending retries survive a Redis restart. The attempt count stays in the database (D-18).

---

## D-43: The dispatcher picks rows with `FOR UPDATE SKIP LOCKED`

**Status:** Accepted · 2026-11-28

**Decision:** Due messages are selected with a `FOR UPDATE SKIP LOCKED` query, which skips rows locked by another process.

**Why:** Two schedulers or workers can never take the same row at the same time.

---

## D-44: The mock provider is a separate compose service

**Status:** Accepted · 2026-11-28

**Decision:** The mock provider runs from the same codebase but as a separate process on its own port, with its own
table. It does not use the application's other modules. The application connects to it over HTTP.

**Why:** Provider latency and timeouts do not slow down the API. The boundary between the systems is realistic.
Switching to a real provider only requires changing the URL.

---

## D-45: Frontend component library: Element Plus

**Status:** Accepted · 2026-11-28 · Revised 2026-11-29 (PrimeVue replaced by Element Plus)

**Decision:** Element Plus is used for UI components, imported as a whole (no auto-import plugin), with its Turkish locale.

**Why:** Components such as a step wizard, searchable selects, number inputs, a date-time picker, dialogs and tables come
ready-made, so no time is spent writing UI components within a one-week timeline. PrimeVue was the first choice, but
PrimeVue 5 (since July 2026) is distributed under a commercial PrimeUI license that requires a license key and shows a
notice without one; the free community license has eligibility conditions and annual renewal, which a reviewer running
`docker compose up` should not have to deal with. PrimeVue 4.5.5 is still MIT but has had no release since April 2026.
Element Plus is MIT, actively maintained and ships a Turkish locale (D-55).

---

## D-46: `/metrics` in Prometheus format

**Status:** Accepted · 2026-11-28

**Decision:** The `/metrics` endpoint responds in the Prometheus text format. A separate statistics endpoint returns JSON for the dashboard.

**Why:** A standard format that tools such as Grafana can connect to directly. The team wants to gain experience with Prometheus in this project.

---

## D-47: Click tracking

**Status:** Accepted · 2026-11-28

**Decision:**
- Links in messages are converted into short redirect links for tracking. Each short code maps to exactly one message
  and link; links contain no personal data. The click is recorded and the person is redirected to the real target.
- Links are kept as short as possible (short domain and short code).
- The link in an SMS counts towards the 160-character limit.
- The dashboard shows, per campaign, send and channel: messages sent, number of people who clicked, click rate,
  goal reached, conversion rate and revenue.

**Why:** The marketer must be able to track campaign performance (D-24). Every character matters in an SMS, so links must be short.

---

## D-48: Git workflow

**Status:** Accepted · 2026-11-28

**Decision:**
- If a remote repository is opened, it is private.
- `main` comes last. `develop` is the main development branch.
- Each module is developed on its own branch created from `develop` and merged into `develop` when done.
- The AI assistant does not perform any git operation, including commits, without approval.

**Why:** The project owner's preference. Control over changes stays with the developer.

---

## D-49: The seed starts with 500 customers

**Status:** Accepted · 2026-11-28

**Decision:** The first seed starts with 500 customers. It is increased when needed (for example, for load testing).

**Why:** Fast setup during development. Large data is not needed yet.

**Note:** Raised to 5,000 customers on 2026-12-04 (D-91).

---

## D-50: Module structure and development order

**Status:** Accepted · 2026-11-28 (approved together with the M1 correction)

**Decision:** Domain logic lives under `app/Domain/<Module>`; controllers stay thin. Modules:

| Module | Responsibility |
|---|---|
| Catalog | What can be queried and which variables can be used |
| Segment | Parsing, validating and compiling a rule into a query; counting the audience |
| Llm | Provider-independent LLM access (Anthropic and fake client) |
| Generation | Producing rules and content from a brief; validation, repair, streaming |
| Content | Content structure, validation, personalization, email HTML |
| Campaign | Campaign lifecycle, approval, cancellation |
| Scheduling | Who receives which message when; queueing due messages |
| Delivery | Sending, rate limiting, error classification, retries, recovering stuck messages |
| MockProvider | Fake SMS and email provider (separate service, D-44) |
| Monitoring | Health, metrics, dashboard data |
| Engagement (after MVP) | Click tracking, goal check, simulator |

Development order:
- **MVP:** M0 infrastructure → M1 data model and seed → M2 Catalog and Segment → M3 Llm and segment generation →
  M4 audience screens → M5 content generation → M6 content and approval screens → M7 MockProvider → M8 approval,
  scheduling and delivery → M9 monitoring and dashboard → M10 MVP wrap-up.
- **After MVP:** P1 multiple sends and planner → P2 product source and product block → P3 goal, skipping,
  notifications, purchase simulation → P4 click tracking and performance screen → P5 sending by usage hours → P6 "+N" image.

**Why:** Modules follow dependency order. Each module ends with something that can be demonstrated.

---

## D-51: Shared rules live in CONTRIBUTING.md

**Status:** Accepted · 2026-11-28

**Decision:** The team's golden rules and git workflow live in `CONTRIBUTING.md`. `CLAUDE.md` imports this file and
adds only instructions specific to the AI assistant.

**Why:** The rules live in one place. Human developers and the AI assistant follow the same rules.

---

## D-52: Code, data model and team rules are in English

**Status:** Accepted · 2026-11-28

**Decision:** Code (identifiers, comments, test names), the data model (tables, columns, enum values), segment rules
and catalog keys, API fields, commit messages, branch names, `CONTRIBUTING.md` and `CLAUDE.md` are written in English.

**Why:** The team may include developers from outside Turkey.

---

## D-53: Commit message format: Conventional Commits

**Status:** Accepted · 2026-11-28 (approved together with the English decision)

**Decision:** Commit messages are written in English in the form `<type>(<scope>): <summary>`. Example:
`feat(segment): add rule validator`. Details are in `CONTRIBUTING.md`.

**Why:** It is visible at a glance which module a change belongs to.

---

## D-54: README and DECISIONS in two languages

**Status:** Accepted · 2026-11-28

**Decision:** `README.md` and `DECISIONS.md` are kept in English, `README.tr.md` and `DECISIONS.tr.md` in Turkish.
Each file links to the version in the other language at the top. Both versions are updated in the same change.

**Why:** The team may include developers from outside Turkey; the Turkish version is kept as well. The case delivery
expects the file names `README.md` and `DECISIONS.md`.

---

## D-55: UI and campaign content in Turkish; prompts in English

**Status:** Accepted · 2026-11-28

**Decision:** The UI used by marketers and the generated campaign texts (SMS, email) are in Turkish. Prompts sent to
Claude are written in English and explicitly ask for Turkish output.

**Why:** Marketers and customers are Turkish. Prompts, however, must be readable and editable by everyone on the team.

---

## D-56: The backend returns error codes and parameters

**Status:** Accepted · 2026-11-28

**Decision:** For errors shown to users, the backend returns a code and parameters instead of text. Example:
`sms_too_long` with `{affected_recipients: 8, limit: 160, longest: 167, shorten_by: 7}`. The UI turns this into the
Turkish sentence (D-07). UI texts are kept in a single file. No translation library is added for now.

**Why:** The backend stays language-independent, UI texts are managed in one place, and no general-purpose
infrastructure is built before it is needed (rule 3).

---

## D-57: A Prometheus server is added to compose in M9; no Grafana for now

**Status:** Accepted · 2026-11-28

**Decision:** In M9 a Prometheus server is added to compose as a separate service that scrapes `/metrics`. Grafana is not added for now.

**Why:** The team wants to learn Prometheus; its own UI is enough to query the metrics. Grafana can be added later if needed.

---

## D-58: LF line endings enforced with `.gitattributes`

**Status:** Accepted · 2026-11-28

**Decision:** The repository has a `.gitattributes` file with `* text=auto eol=lf`. Text files use LF line endings in
the repository and in every working copy.

**Why:** Some machines have `core.autocrlf=true` (the Git for Windows default), which checks files out with CRLF.
Shell scripts with CRLF line endings fail inside Linux containers.

---

## D-59: M0 stack versions and tooling

**Status:** Accepted · 2026-11-28

**Decision:**

| Component | Version |
|---|---|
| PHP | 8.5 |
| Laravel | 13 |
| PostgreSQL | 18 |
| Redis | 8.10 |
| Node (inside the container) | 26 (active LTS) |
| nginx | 1.30 (stable branch) |
| Laravel Horizon | 5.x |
| Frontend | Scaffolded with create-vue: Vue 3.5, Vite 8, Vue Router 5, Pinia 4, Vitest 4.1, TypeScript 6.0. Element Plus 2.14 arrives in M4 (D-45) |

- Redis client: the phpredis extension.
- PHP extensions are installed in the Dockerfile with `install-php-extensions`.
- Code style: Pint (backend), ESLint and Prettier (frontend).
- Backend tests: PHPUnit.

**Why:** The newest releases of PHP (8.6.0), PostgreSQL (19.0) and Redis (8.12.0) came out less than two weeks ago;
the previous versions are mature and still supported. phpredis is Laravel's default Redis client and is faster than
the pure-PHP predis. `install-php-extensions` installs extensions together with their system packages in one line,
which is shorter and less fragile than installing them by hand. A shared code style keeps the team's code consistent.
PHPUnit is Laravel's default test framework.

**Note:** The Vitest and TypeScript versions are the ones create-vue picked as compatible with the rest of its
template (Vitest 4.1, not the latest 5.x; TypeScript 6.0). This was fixed when the project was scaffolded in M0.

---

## D-60: Authentication with Laravel Sanctum

**Status:** Accepted · 2026-11-28

**Decision:** Laravel Sanctum is installed and a small login system is built. API requests without authentication are rejected.

**Why:** There must be no unauthorized access to the system.

**Note:** Details are in D-61.

---

## D-61: Authentication details

**Status:** Accepted · 2026-11-28

**Decision:**
- Sanctum is used in SPA mode: the session lives in an httpOnly cookie; no API tokens are issued.
- There is no registration screen. The seed creates a demo marketer account whose email and password come from env.
  Login attempts are limited to 5 per minute.
- Endpoints that do not require a login: `/health`, `/health/ready`, `POST /api/login`, `/sanctum/csrf-cookie` and the
  click links `/r/{code}` (P4). `/metrics` needs no user login but is protected by a static token that Prometheus sends.
  The Horizon dashboard is only available to logged-in users.
- The backend never redirects a guest: the login screen is the frontend's, so a request without a session gets
  `unauthenticated` (401), also when a page such as the email preview is opened directly. The session cookie only counts
  for requests from the frontend's origin (Sanctum's stateful domains).
- Data model: Laravel's built-in `users` and `sessions` tables are used; `campaigns` gets `created_by` and `approved_by`.
- Placement: the backend part (Sanctum, the `login`, `logout` and `me` endpoints, the demo user, tests) is built in M0;
  the login screen comes in M4.

**Why:** Through the Vite proxy the browser sees the frontend and the API on the same address, which is exactly the
case Sanctum's SPA mode is designed for. A cookie that JavaScript cannot read cannot be stolen through XSS, unlike a
token kept in localStorage, and the SSE request is authenticated by the same cookie. Health checks and click links
must work without a login. Building the backend part in M0 means every endpoint written from M2 on is protected from the start.

---

## D-62: Body of user-facing API errors

**Status:** Accepted · 2026-11-29

**Decision:** User-facing API errors have the body `{"error": {"code": "...", "params": {...}}}`. `code` is a stable
snake_case identifier; `params` holds the values the UI needs to build the message and is an empty object when there
are none. M0 uses it for `invalid_credentials` (422), `unauthenticated` (401) and `too_many_attempts` (429, with
`retry_after`). The body is built in one place, `App\Http\ApiError`. Field validation errors still use Laravel's
default format for now.

**Why:** It makes D-56 concrete: every error has the same shape, and the UI can map each code to Turkish text.

---

## D-63: Data model, and which module creates each table

**Status:** Accepted · 2026-11-29

**Decision:**
- The whole data model is designed up front (D-36), but each table's migration is added in the module that first uses it.
- M1 creates the customer data the segment engine queries:
  - `customers`: first and last name, unique email, unique phone, city, birth date, signup date, `sms_opt_in`, `email_opt_in`
  - `products`
  - `customer_events`: behavior events with product and time; `source` is `seed` or `simulator` (D-33)
  - `customer_activity_profiles`: a pattern and 24 hourly weights per customer (D-25)
- Later modules add `campaigns` and `llm_calls` (M3), `campaign_waves` and `campaign_contents` (M5),
  `campaign_recipients` and `deliveries` (M8).
- `campaigns` and `deliveries` use UUIDs: the delivery ID is the provider's idempotency key (D-18), and campaign URLs
  do not expose sequential numbers.
- Consent is stored as on/off flags without history; that is enough for the check right before sending (rule 5).
- Times are stored in UTC; a customer's local time is Turkey time (D-25).

**Why:** Designing the model up front means later features need no large changes; creating tables only when they are
used avoids unused infrastructure (rule 3).

**Note:** Purchases are modeled with order tables (D-65); product images in D-66.

---

## D-64: Seed data

**Status:** Accepted · 2026-11-29

**Decision:**
- A fixed random seed produces the same data on every machine.
- Turkish names (Faker `tr_TR`); about 5% are deliberately long (double first names, long surnames).
- Emails use the reserved `@example.com` domain. Phone numbers are random `+90 5xx` numbers and only ever reach the mock provider.
- Cities: İstanbul about 35%, then Ankara, İzmir, Bursa, Antalya and others.
- Consent: about 65% for SMS, about 75% for email.
- Products in several categories (about 60; 184 since D-91).
- Behavior over the last 120 days: product views partly turn into cart additions and those partly into purchases,
  tuned so that the sample brief's audience is not empty.
- Activity profiles: 4 patterns (morning, midday, evening, night owl) with some randomness; about 5% of customers have none.
- `SEED_CUSTOMERS` sets the customer count; the default is 500 (D-49), 5,000 since D-91.
- `app:seed-if-empty` checks for customers instead of users, so existing databases receive the customer data without being wiped.
  It seeds in one transaction: an interrupted seed leaves nothing behind, so the next start seeds again instead of
  skipping a database that has customers but no behavior.

**Why:** Reproducible demos and tests; real cases for the limit check after personalization (D-07); a reserved email
domain guarantees no real mailbox is ever addressed (D-02); customers without a profile exercise the planner's fallback.

---

## D-65: Purchases are stored as orders

**Status:** Accepted · 2026-11-29

**Decision:**
- `orders`: customer, total amount, time the order was placed, `source` (`seed` or `simulator`).
- `order_items`: order, product, quantity, unit price, line total.
- Purchases are not stored again as events: `customer_events` only holds product views and cart additions.
- The catalog knows which table each behavior is read from; purchase conditions query the order tables. The rule structure (D-29) does not change.
- Returns and cancellations are not modeled for now; every order counts as placed.

**Why:** With purchase events only, an order with three products would count as three orders, and the average order
value could not be computed. Marketers think in orders, and real e-commerce data looks like this. Keeping purchases in
one place avoids storing the same fact twice (rule 4).

---

## D-66: Product images come from an external CDN

**Status:** Accepted · 2026-11-29

**Decision:**
- `products.image_url` holds the full address of a webp image on an external CDN, set up as if the images were in an
  S3 bucket. The application only reads these URLs; it never stores or serves images.
- Source: DummyJSON, fake product data published for testing and prototyping (webp images on its CDN). The selected
  products get Turkish names and TRY prices, because product names appear in Turkish SMS and email texts (D-55).
  The list lives in the repository as a fixture file.
- Considered and not chosen for now: an S3-compatible storage service in compose with the images uploaded at startup.
  It would work offline, but it adds a service, the AWS SDK and an upload step, and it would redistribute the images.

**Why:** Images stay outside our own system, as requested, and the MVP gets no extra infrastructure. Since the
application only reads `image_url`, moving to a real bucket later only means changing the URLs.

**Impact:** Without internet access the images are not shown; the rest of the flow keeps working.

---

## D-67: Segment rule format

**Status:** Accepted · 2026-11-29

**Decision:**
- A rule is a tree whose root is always a group: `{"type": "group", "match": "all" | "any" | "none", "children": [...]}`.
  `none` means none of the children match; negation is a value of the group, not a separate node type.
- `attribute`: `{"field", "op", "value"}`, for example `{"field": "city", "op": "in", "value": ["İstanbul"]}`.
- `event`: `{"event", "within_days", "filters"?, "aggregate", "op", "value"}`. "Never did it" is written as `count` `eq 0`.
- `sequence`: `{"first": {"event", "within_days", "filters"?}, "not_followed_by": {"event", "same_product", "within_days"?}}`.
- Limits (D-29): at most 3 levels of groups, at most 20 conditions, a time window of 1–365 days.

**Why:** One structure expresses very different briefs (D-04). Making negation a group value keeps the tree small and
gives Claude, the editor and the compiler one less node type to handle.

---

## D-68: Field catalog

**Status:** Accepted · 2026-11-29

**Decision:**
- Customer attributes:
  - `city`: one of the 81 provinces; matched without regard to case or Turkish characters ("istanbul" becomes "İstanbul"). Operators `in`, `not_in`.
  - `gender`: `female` or `male` (added by D-91). Operators `in`, `not_in`.
  - `age` (from the birth date) and `days_since_signup` (from the signup date). Operators `eq`, `gt`, `gte`, `lt`, `lte`, `between`.
- Events: `product_view` and `cart_add` are read from `customer_events`; `purchase` from `orders` and `order_items` (D-65).
  Filters: categories and product IDs.
- Aggregates: `count` is the number of events, and for `purchase` the number of orders that contain a matching item;
  `total_amount` (purchase only) is the sum of the matching order lines.
- Sequences: `first` is `product_view` or `cart_add`; `not_followed_by` is `cart_add` or `purchase`.
- The catalog API returns keys only; the frontend adds the Turkish labels (D-56).

**Why:** Gives the validator, the editor and the prompt one shared definition of what can be queried (rule 4).

---

## D-69: JSON Schema validation with `opis/json-schema`

**Status:** Accepted · 2026-11-29

**Decision:** The structural check of a segment rule uses `opis/json-schema` against
`backend/resources/schemas/segment-rule.schema.json`. The schema describes the structure only; whether a field,
event or value actually exists is checked against the catalog.

**Why:** D-39 needs the schema given to Claude and the backend validation to be the same file, so a PHP JSON Schema
validator is required. `opis/json-schema` supports draft 2020-12 and self-referencing schemas, which the rule tree needs.
`justinrainbow/json-schema` targets older drafts; Laravel's validator does not read JSON Schema, so the schema would be written twice.

---

## D-70: Segment API

**Status:** Accepted · 2026-11-29

**Decision:**
- `GET /api/catalog`: fields, operators, events, filters, limits, cities and categories for the rule editor.
- `POST /api/segments/preview` with `{rule}`: for a valid rule, 200 with the audience size (`total`, `sms`, `email`) and
  the normalized rule; for an invalid rule, 422 with `invalid_segment_rule` in the D-62 format, where `params.errors`
  lists each problem as `{path, code, params}`, for example `{"path": "children[1].field", "code": "unknown_field", "params": {"field": "gender"}}`.
- Both endpoints require a logged-in user.

**Why:** The editor needs the catalog to build its controls and a live count while the rule changes (D-29). Error
codes with a path let the UI point at the exact part of the rule that is wrong.

---

## D-71: Claude returns JSON through structured outputs; the rule schema is unrolled to the depth limit

**Status:** Accepted · 2026-11-29

**Decision:**
- Claude returns its answer through structured outputs (`output_config.format` with a JSON Schema), which guarantees
  the response matches the schema. Forced tool use is not used: current models reject it with a 400.
- Structured outputs do not support self-referencing schemas, `if/then`, `minItems` or numeric bounds. The rule schema
  is therefore unrolled to the 3-level limit (D-29): a level-1 group holds conditions or level-2 groups, a level-2
  group holds conditions or level-3 groups, a level-3 group holds conditions only. The condition kind is chosen with `anyOf`.
- Empty groups and numeric bounds are checked by the backend's semantic validation (`empty_group` for an empty group).
- Schema errors are reported only for the `anyOf` alternative whose `type` matches the node, so they stay precise.

**Why:** The API guarantees the structure, Claude and the backend keep using one file (D-39), and the depth limit is
now part of the schema itself. Keeping two schemas would break D-39; a non-forced tool would lose the structure guarantee.

---

## D-72: The official Anthropic PHP SDK

**Status:** Accepted · 2026-11-29

**Decision:** The Anthropic adapter calls Claude through the official PHP SDK (`anthropic-ai/sdk`). Only the adapter
uses it; everything above the `LlmClient` interface is SDK-independent.

**Why:** The SDK is maintained, typed, and handles retries, streaming and error types; writing the HTTP calls with
Laravel's client would reimplement that. Tests do not touch the SDK because the fake LLM plugs in below it (D-38).

---

## D-73: Model and request settings

**Status:** Accepted · 2026-11-29

**Decision:**
- Model: `claude-sonnet-5-5`, configurable with `ANTHROPIC_MODEL`.
- Effort is set explicitly with `ANTHROPIC_EFFORT` (default `medium`). Thinking stays at the model default (adaptive);
  Sonnet 5.5 rejects turning it off.
- A refused request (`stop_reason: refusal`) is reported to the UI as `llm_refused`. The server-side fallback
  (`fallbacks: "default"`), which sends a refused request to another model, is enabled.

**Why:** This is a technical case that runs locally; Sonnet 5.5 costs half of Opus 5.5 ($2 / $10 per million input /
output tokens instead of $4 / $20). The model choice is the project owner's.

---

## D-74: Segment generation and the campaign API

**Status:** Accepted · 2026-11-29 · Revised 2026-11-29 (the answer also proposes the link target, D-79) · Revised 2026-12-03 (a changed brief can be sent with generation; a manual edit clears the assumptions, D-87)

**Decision:**
- Claude's output for a segment is `{rule, assumptions, link}`. `assumptions` are the interpretations Claude made of the
  brief, written in Turkish and shown to the marketer; `link` is the proposed link target (D-79). The call is not
  streamed; if validation fails, Claude tries to fix it once (D-40). Every call is logged in `llm_calls`.
- `campaigns` (D-63): UUID, name, brief, channels, status (`draft` → `audience_ready`), segment rule and its source
  (`llm` or `manual`), assumptions, which LLM driver produced the rule, `created_by`, `approved_by`, `approved_at`, `cancelled_at`.
- `llm_calls`: purpose, driver, model, request, raw response, validity, errors, attempt number, stop reason, latency, token counts.
- Endpoints: `POST /api/campaigns` (brief and channels), `GET /api/campaigns/{id}`,
  `POST /api/campaigns/{id}/segment/generate`, `PUT /api/campaigns/{id}/segment` (a manually edited rule; same validation).
  Errors: `segment_generation_failed` (422) and `llm_unavailable` (503).
- Prompts are in English and ask for Turkish output (D-55); the segment prompt describes the catalog (D-68).

**Why:** Shows the marketer how the brief was read, keeps the rule editable, and makes cost and failures measurable.

---

## D-75: The fake LLM

**Status:** Accepted · 2026-11-29

**Decision:**
- `LLM_DRIVER` selects `fake` (default) or `anthropic`.
- In tests the fake returns responses queued by each test, so invalid-then-fixed output, refusals and timeouts can be exercised.
- In development without a key, the fake builds a plausible rule from the brief (city names, "sepet", "son N gün").
  Results it produced are marked as such, so the UI can say so.

**Why:** The whole flow works and is testable without an API key (D-03); the real adapter can be switched on with one setting.

---

## D-76: Campaign list endpoint

**Status:** Accepted · 2026-11-29

**Decision:** `GET /api/campaigns` returns campaigns newest first, 20 per page, with Laravel's pagination fields. List
items carry no audience counts, so the list does not run one audience query per row.

**Why:** The campaign list screen (M4) needs it; audience counts belong to the campaign page.

---

## D-77: The frontend's HTTP layer is a small `fetch` wrapper

**Status:** Accepted · 2026-11-29

**Decision:** All API calls go through one small wrapper around the browser's `fetch`. It sends JSON, adds the Sanctum
CSRF header (`X-XSRF-TOKEN` from the `XSRF-TOKEN` cookie, fetched from `/sanctum/csrf-cookie` when missing), retries
once after a 419, turns error responses into one typed error (D-62 codes and Laravel field validation errors), and
reports 401 so the app can send the user to the login screen. No axios.

**Why:** M5 streams generated text over SSE, which is read from `fetch`'s response body anyway; one mechanism for normal
requests and streams instead of two, and no extra dependency. Axios's real advantage would only be the automatic CSRF
header, which is a few lines here.

---

## D-78: Screens are responsive and easy to use on a phone

**Status:** Accepted · 2026-11-29

**Decision:** Every screen that is built or changed gets a responsive mobile view in the same change (golden rule 7
in `CONTRIBUTING.md`). It is checked at 360 px width and on a desktop screen: no horizontal page scrolling, no
cut-off text or controls, controls large enough to tap, and the main action easy to find. How a screen adapts is chosen
per screen; for example, a table can turn into a list of cards on a narrow screen.

**Why:** The goal is the highest usability: the marketer should get the task done without effort, also from a phone.
360 px is the width of the narrowest common phones, so a screen that works there works on the others.

---

## D-79: Campaign links are built automatically from a link target

**Status:** Accepted · 2026-11-29

**Decision:**
- Content contains only the `{{link}}` placeholder; the backend fills it for each recipient. The marketer never types a
  link per recipient.
- A campaign has a link target. Claude proposes it together with the segment rule (D-74); the marketer can change it.

  | Type | Link |
  |---|---|
  | `product` | The product the recipient is interested in: `{SHOP_URL}/productDetails?productId={id}`. Without such a product, the shop's home page |
  | `cart` | `{SHOP_URL}/cart` |
  | `category` | `{SHOP_URL}/category?slug={category}`; the category must be in the catalog |
  | `home` | `{SHOP_URL}` |
  | `custom` | An address the marketer enters once per campaign. It must be on the shop's host, a subdomain of it, or a host in `CAMPAIGN_LINK_HOSTS` (`link_not_allowed` otherwise). Only the marketer can choose it |

- The product of a `product` link: the latest product the recipient added to the cart and did not buy afterwards;
  otherwise the latest product they viewed and did not buy afterwards. It looks back over the widest time window of the
  rule's behavior conditions (30 days when there is none). When the rule filters categories or products, only those
  count, with the segment's own filter code: a product must match all filters of one condition, and each condition
  counts on its own. Conditions under a `none` group are skipped, because they describe behavior the audience does not
  have.
- One class builds the links, so the preview, the approval check and sending get the same link (D-31). The chosen
  product is fixed at approval (D-41, M8).
- Changing the target needs no rewriting of the texts, because they contain the placeholder; the limits are checked
  again with the new links whenever the content is checked.
- `PUT /api/campaigns/{id}/link` changes the target. The shop's address and paths are set in `config/shop.php` and `SHOP_URL`.
- Later: the email's product block (P2) uses the same selection; click tracking (P4) will route links through a redirect.

**Why:** Typing a link for each recipient is not workable. The page a campaign leads to depends on the campaign, so it
is a setting of the campaign rather than of the recipient. Claude can tell from the brief what kind of page fits but
never writes a URL (D-32).

---

## D-80: Content, personalization and checks

**Status:** Accepted · 2026-11-29

**Decision:**
- **Fields:** SMS content is `{text}`. Email content is `{subject, preheader, headline, paragraphs (1–3), button_text}`.
  Their JSON Schemas (`resources/schemas/*-content.schema.json`) are the structured output schemas given to Claude and
  the backend's structural check (D-39).
- **Placeholders:** `{{first_name}}`, `{{last_name}}`, `{{city}}` and, in SMS only, `{{link}}`; the email's button
  opens the link. Every placeholder always has a value. Any other text between double braces is an `unknown_variable`.
- **Text rules:**
  - No HTML (`html_not_allowed`).
  - No URLs or `www.` addresses (`url_not_allowed`).
  - No suffix attached to a placeholder (`suffix_after_placeholder`): a Turkish suffix changes with the word, so
    `{{city}}'deki` is right for İzmir and wrong for Ankara. The prompt asks Claude to let each placeholder stand
    alone, and approval runs these checks again, so content stored before the rule cannot be sent.
    (Added 2026-12-02 after the live API run.)
  - No empty fields.
  - At most 3 paragraphs.
  - Template upper bounds that keep the email layout readable (`field_too_long`): preheader 120, headline 80,
    paragraph 600 and button text 30 characters.
  - Surrounding whitespace is trimmed; nothing else in a text is ever changed (rule 5).
- **Limits after personalization (D-07):**
  - The SMS text (160) and the email subject (80) are rendered and measured for every recipient. A recipient is a
    customer the segment rule matches who accepts the channel.
  - A text that is too long gives `text_too_long` with the limit, the number of recipients, the longest length and how
    much to shorten. The UI shows these in the D-07 sentence.
  - Characters are counted as Unicode characters: "İ" and "a" are one character each. This is not an SMS segment count.
- **Preview sample:** the recipient with the longest name (D-31), or one the marketer picks from the audience.
- **Generation (D-30, D-40):**
  - Each channel is generated with its own call.
  - The prompt contains the brief, the campaign name, the segment assumptions, the number of recipients, the longest
    value of each placeholder in the audience and what the link opens. This lets Claude keep within the limits on the
    first try.
  - An answer that fails validation or the limit check goes back to Claude once with the problems.
  - Every call is logged in `llm_calls` (`content_sms`, `content_email`).
- **Edits:** edited content goes through the same validation and limit check and is stored only when it passes. The
  preview endpoint checks unsaved fields.
- **Tables (D-63):**
  - `campaign_waves`: one row per send; the MVP has one.
  - `campaign_contents`: one row per send and channel. It holds the fields with their placeholders, the source
    (`llm`/`manual`), the LLM driver and the template version (`sms-v1`, `email-v1`, D-41).
  - Rendered texts are not stored.
- **Status:** a campaign becomes `content_ready` when every selected channel has content. It goes back to
  `audience_ready` when a channel is missing and to `draft` when there is no rule.
- **Email HTML (D-32):** the email is built from a Blade template with tables and inline styles. Every personalized
  text is HTML-escaped. The shop name comes from `SHOP_NAME`.
- **Endpoints:**
  - `PUT /api/campaigns/{id}/contents/{channel}`: save edited content.
  - `POST /api/campaigns/{id}/contents/{channel}/preview`: unsaved fields; an optional `customer_id` picks the sample.
    It returns the message for the sample, the problems, and for each limited field its limit and the longest
    personalized length, also when it fits, so the editor can show "longest 148 / 160".
  - `GET /api/campaigns/{id}/contents/email/preview`: the stored email as HTML.
  - The catalog lists the placeholders per channel and the link types.

**Why:**
- Checking every recipient is the only way to keep the limit promise of D-07 and rule 5.
- Giving Claude the longest values turns most limit problems into first-try successes instead of repairs.
- Counting characters as people read them matches the 160 and 80 limits of the case. Counting GSM segments would
  measure something else (Turkish letters force UCS-2 and 70-character segments).

---

## D-81: Content is streamed per channel over Server-Sent Events

**Status:** Accepted · 2026-11-29

**Decision:**
- **Endpoint:** `POST /api/campaigns/{id}/contents/{channel}/generate` answers with `text/event-stream`. One stream per
  channel, so both channels can be generated at the same time and either can be regenerated on its own (D-30).
- **Events:**
  - `attempt` `{attempt}` when a try starts.
  - `delta` `{text}` for each piece of Claude's JSON answer.
  - `done` `{campaign}` after the content is validated and stored.
  - `error` `{code, params}`, for example `llm_unavailable`, `llm_refused` or `content_generation_failed` with the
    problems.
  - Problems found before the stream starts are ordinary JSON errors: `audience_not_ready` (409), `channel_not_selected` (422).
- **What the backend sends:** Claude's raw text, piece by piece. The screen shows the fields as they are written by
  reading the incomplete JSON (M6). The validated `done` event is the result that counts.
- **Getting the stream through:**
  - The official SDK's streaming call (`createStream`) runs with a Guzzle client in streaming mode. The default HTTP
    client would wait for the whole answer.
  - Laravel's event stream sends `X-Accel-Buffering: no`, so nginx does not buffer.
  - Verified through the Vite proxy: the pieces arrive one by one.
- **The fake LLM** streams its answer in small pieces with a short pause in development (`LLM_FAKE_STREAM_DELAY_MS`,
  0 in tests).
- `LlmClient` gains `stream()`, which yields text and returns the complete response, so the fake still plugs in at
  the lowest layer (D-38).
- **On screen (added 2026-12-04, changed the same day):** while Claude writes a channel, the screen keeps the
  editor's layout, so nothing jumps. The text flows into the editor's own fields, read-only; empty fields shimmer and
  the preview side says that Claude is writing, then that the text is being checked. The link row and the step bar stay
  in place but cannot be used. When the first check is back, the fields become editable and the preview fades in.

**Why:**
- D-13 asks for SSE.
- The request is a `POST` read with `fetch` (D-77), so it carries the CSRF header like every other change.
- Sending the raw pieces keeps the backend simple. Turning partial JSON into per-field events in PHP would need a
  streaming JSON parser for no extra benefit.

---

## D-82: Content and review screens

**Status:** Accepted · 2026-11-29 · Revised 2026-11-30 (approval and sending on step 4, D-84)

**Decision:**
- **Step 4 before approval** is a summary, a final check and the approval:
  - The summary shows the campaign, the audience counts of the selected channels, the link target and the rule.
  - Each channel's saved content is checked against every recipient and shown for the sample recipient.
  - The "Onay ve gönderim" card holds the send settings: now or at a date and time, Turkey time, and the quiet hours
    prefilled from the backend's defaults. Below them the plan shows when sending starts and whether quiet hours
    moved it.
  - "Onayla ve zamanla" asks for confirmation. It is enabled only when every channel's check has passed. If approval
    is blocked, each problem is listed with its channel and field, with a button back to the content step.
- **Step 4 after approval** shows the sending card:
  - Progress, message counts per channel and status, the start and last send time, and the sending limit.
  - It polls every second until the campaign is completed or cancelled (D-14).
  - "Gönderimi iptal et" asks for confirmation.
  - The audience and content steps open read-only with a notice. They have no edit, save or generate controls, so
    opening them never starts a generation.
- **When content is generated:**
  - "İçeriğe geç" on the audience step opens the content step with `generate=1` when a selected channel has no
    content. The page removes the flag and generates every missing channel in parallel.
  - Opening the content step any other way never starts an LLM call. A channel without content offers "İçerik üret".
  - "Yeniden üret" asks first when the content was edited by hand or has unsaved changes.
- **While generating:** the text appears as Claude writes it, read from the incomplete JSON (D-81). SMS shows in a
  phone bubble, email as its fields. A second attempt shows that Claude is repairing the text. The validated result
  replaces it.
- **When generation fails (D-40):** Claude's last answer is loaded into the editor as unsaved changes. The problems
  are marked next to their fields, so the marketer can fix and save.
- **Editing:**
  - 400 ms after each change the backend checks the fields against every recipient. The editor shows the sample
    recipient (longest name, D-31), the message for them, the template length and the longest personalized length
    against the limit. Problems are shown next to the field they belong to.
  - Placeholders are inserted with buttons at the cursor, so the marketer never types `{{first_name}}`.
  - The email is previewed in a sandboxed iframe with the backend's HTML (D-32); on a phone, the form and the preview
    are two tabs.
  - Saving is per channel and is possible only when something changed and the latest check passed. Leaving the page
    with unsaved changes asks first.
- **Link target:** chosen on the content step, because the link's length counts in the SMS limit. Saving it checks
  every channel again. An unsaved link change counts like unsaved text: "Kontrole geç" waits and leaving asks first.
  A save still running counts as unsaved too, because its answer changes what is stored. "Kaydedildi" is shown only
  for the values that were saved.
- **Navigation:**
  - The step bar opens the steps the campaign's status allows: content needs an audience, the review needs content
    for every selected channel.
  - The campaign list opens a campaign at its review step when its content is ready or it is approved, otherwise at
    its audience. Opening a campaign therefore never starts a generation.
  - "Kontrole geç" is enabled when every selected channel has saved content and nothing is unsaved.
- When both channels finish generating at about the same time, the content step reads the campaign again, so the
  slower answer cannot hide the other channel's content.

**Why:**
- The marketer sees the text being written, can fix what fails instead of starting over, and always knows whether
  every recipient's message fits.
- Approving in M6 without fixing the recipient list would have created "approved" campaigns that do nothing, and
  given approval a different meaning in M8.

---

## D-83: The mock provider and the provider adapter

**Status:** Accepted · 2026-11-30

**Decision:**
- **Service (D-44):**
  - The `mock-provider` compose service uses the same image and code. It runs its own php-fpm pool with up to 40
    workers, and nginx serves it on port 8081.
  - The role decides the routes. The container with `MOCK_PROVIDER=true` loads only the provider's routes, and the
    application loads only its own. The test suite loads both, so the two sides can be tested against each other.
  - The code lives in `app/MockProvider` and uses nothing else of the application.
- **Storage:**
  - The provider keeps its tables in its own `scc_provider` database on the same PostgreSQL server, with its own
    connection. The application never reads it.
  - The init service creates the database when a data volume predates it.
- **API:**
  - `POST /v1/sms` with `{to, text, metadata}` and `POST /v1/email` with `{to, subject, preheader, html, metadata}`.
  - An `Idempotency-Key` header is required. A repeated key returns the first answer and stores nothing new (D-18).
    A key the provider already accepted is answered before any failure is simulated.
  - `GET /v1/messages/{key}` tells whether a message with that key was accepted.
  - Answers: `202` with the provider's ID; `422` for an invalid request or recipient; `429` with `Retry-After`; `503`;
    `500`/`504`.
- **How the application reads an answer:**

  | Answer | Outcome |
  |---|---|
  | 2xx | sent |
  | 4xx except 408 and 429 | rejected for good |
  | 429 | rate limited, wait `Retry-After` |
  | no connection (cURL 6/7), 503, 408 | not sent, safe to retry |
  | 500, 502, 504, timeout while waiting | uncertain |

  A 500 is not "transient": the provider may have taken the message before failing. After an uncertain attempt, the
  next attempt asks `GET /v1/messages/{key}` first:
  - If the provider has the message, it counts as sent and is not sent again.
  - If it does not, or the lookup fails, the message is sent again with the same key. A provider that does have it
    replays its first answer.
- **Simulated failures:**
  - Default rates per request:

    | Failure | Rate |
    |---|---|
    | 429 | 1% |
    | 503 | 0.5% |
    | 500 before storing | 1% |
    | 500 after storing | 1% |
    | Timeout before storing | 0.25% |
    | Timeout after storing | 0.25% |

  - "After storing" takes the message but loses the answer.
  - 1% of addresses are invalid. The address's hash decides which, so the same recipient always gets the same answer.
  - Latency is 30–200 ms. A timeout answers after 6 s; the application waits 5 s.
  - `MOCK_PROVIDER_FAILURES=off` turns all failures off for demos. Tests run with failures off and set what they need.
- **Scenarios:**
  - Outcomes can be queued per recipient, for example `["rate_limited", "accepted"]`, through
    `POST /mock/scenarios` or directly in tests. They are used in order before the random simulation, and other
    recipients are not affected.
  - Tests cover, attempt by attempt, that the provider ends up with the message at most once:
    - 429 then sent
    - 503 then sent
    - 500 before or after storing
    - timeout before or after storing
    - a failing lookup
    - an invalid number
    - five 500s in a row
    - no connection
- **Inbox:** http://localhost:8081 lists every accepted message, newest first, filtered by channel and campaign, with
  the email shown in a sandboxed iframe. Each message is shown under its campaign's name, which the application sends in
  the message's `metadata` with the campaign ID, because the provider never reads the application's database. Messages
  accepted before names were sent show the campaign ID. The recipient's name is sent the same way (`recipient_name`)
  and shown next to the address; only the address of the message's own channel is sent. No login, since it is a local
  fake of an external service.
- **Application side (Delivery module):**
  - `MessageProvider`, implemented by `HttpMessageProvider`, sends with a 5 s timeout, using the message's ID as the
    idempotency key.
  - `DeliveryAttempt` runs one attempt, including the lookup after an uncertain one.
  - Counting attempts, waiting between them and the rate limit belong to M8 (D-42).
- **Throughput, accepted as a limit of the development environment:**
  - On Docker Desktop for Windows with the source bind-mounted, the provider takes about 45–50 messages per second,
    measured from inside the Docker network with 40 parallel requests. Its empty health endpoint takes about 118
    requests per second, so the limit is Laravel starting for every request.
  - The sending side (Horizon workers) is long-running and not affected.
  - The per-channel sending limit (D-12) is configurable, with a default of 50 messages per second (D-84). That is
    within the case's maximum of 100, and tests check that the limit holds.

**Why:**
- A separate process and database keep the boundary of a real external service.
- Treating 500 and timeouts as uncertain, settled by a lookup and the idempotency key, is what keeps "the same
  message never reaches the same person twice" true when the provider fails mid-request.
- Scripted scenarios make every retry path testable and demonstrable, not only probable.

---

## D-84: Approval, scheduling and queued sending

**Status:** Accepted · 2026-11-30 · Revised 2026-11-30 (cancel, quiet hours and uncertain messages after the QA review)

**Decision:**
- **Scope (M8):**
  - A single send per campaign. Multiple sends come with P1 (D-08).
  - Two modes: immediate and scheduled. Sending by usage hours comes with P5 (D-21).
  - Quiet hours default to 22:00–09:00 Turkey time, and the marketer can change them at approval. Equal start and
    end mean no quiet hours.
  - `SendPlanner` moves a start that falls in quiet hours to their end. `POST /api/campaigns/{id}/plan` shows the
    send time and whether it moved, without storing anything (D-25).
- **Approval** (`POST /api/campaigns/{id}/approve`) runs in one database transaction with the campaign row locked:
  - Only a `content_ready` campaign can be approved. Approving an approved campaign returns it unchanged (D-18,
    layer 4).
  - The content is checked once more against every recipient. Any text over its limit blocks approval with
    `approval_blocked`, and nothing is created (D-07).
  - The recipients and each person's product are fixed in `campaign_recipients` (D-41). One `deliveries` row per
    message is created with its send time (D-15). Its ID is the provider's idempotency key.
  - The campaign becomes `scheduled` and is locked. The rule, content and link endpoints answer 409
    `campaign_locked`; previews still work.
  - After approval, previews and checks read the recipients fixed then, each with the product fixed for them, through
    the same code that builds the messages (D-31). They show exactly what is sent, whatever the rule or the
    customers' behavior did since.
  - Every change to the rule, content or link locks the campaign row and checks the status again before writing. A
    change that started before approval and finishes after it, such as a generation still running, is refused with
    `campaign_locked`. It can neither change what was approved nor move the campaign back to an editable status.
- **Statuses:**
  - Campaign: `draft → audience_ready → content_ready → scheduled → sending → completed`, or `cancelled`.
  - Message: `scheduled → queued → sending → sent`. It can also be `retry_wait`, `failed`, `skipped` (consent
    withdrawn) or `cancelled`.
- **Cancelling** (`POST /api/campaigns/{id}/cancel`):
  - Messages not yet handed to the provider (scheduled, queued, waiting for a retry) are cancelled.
  - A message whose last attempt was uncertain may already be at the provider, so it is not cancelled blindly. The
    worker asks the provider right away: if the provider has it, it is `sent`; otherwise it is `cancelled`.
  - A message being sent at that moment finishes and its outcome is recorded, but it is never sent again. After a 429
    or a "not sent" it is `cancelled`; after an uncertain answer the provider is asked, as above.
  - Cancelling again changes nothing.
- **Sending rate (D-12):**
  - The default is 50 messages per second per channel, 100 in total. `DELIVERY_RATE_PER_SECOND` changes it, capped
    at 100.
  - The limit is shared by all campaigns.
  - It is enforced in two layers:
    1. The dispatcher (`deliveries:dispatch`, every second, `FOR UPDATE SKIP LOCKED`, D-43) moves due messages to
       their channel's queue (`sms`, `email`). It keeps at most one second of the rate waiting in each queue. When
       the provider is slower than the rate, the rest waits in the database, in order, instead of piling up in Redis.
    2. Right before the provider call, the worker takes a slot from a Redis limiter that spaces sends evenly (GCRA).
       At 50 per second a send may start every 20 ms. Redis's own clock is used, so no second ever carries more than
       the limit and the provider never gets a burst.
- **Sending one message:**
  1. The worker loads the message.
  2. If the last attempt was uncertain, it asks the provider first (D-83). If the provider has the message, it is
     `sent`, whatever changed since, and nothing else happens. Asking is not a send attempt.
  3. It decides whether a new send may start. Not for a cancelled campaign (`cancelled`), a withdrawn consent
     (`skipped`, rule 5) or a text now over its limit (`failed` with `text_too_long`; it is never shortened). If the
     provider could not say whether it has the message, the message is not closed with a status that could be wrong:
     the provider is asked again later. This counts as an attempt; without attempts left the message fails as
     uncertain (D-18).
  4. It renders the text with the product fixed at approval and the customer's current name (D-31, D-41).
  5. It takes a send slot. It waits up to 1 s; a longer wait sends the job back to the queue.
  6. It checks the campaign's quiet hours. If they have begun, for example because the job ran late, the message waits
     for their end. This is not an attempt.
  7. It claims the message with a single `UPDATE` from `queued` to `sending` and adds one attempt (D-18, layer 2). The
     claim fails for a cancelled campaign, and the same statement checks the consent again, so a consent withdrawn
     while the provider was asked or while the worker waited for a send slot is respected (rule 5). A refused claim
     closes the message as `cancelled` or `skipped`, unless it is still unknown whether the provider has it.
  8. It calls the provider. If the provider could not say whether it has the message, the message goes out again with
     the same key, and a provider that has it answers with its first result.
  9. It records the outcome.
- **Outcomes and retries (D-18, D-42):**

  | Outcome | What happens |
  |---|---|
  | Sent | `sent` |
  | Rejected | `failed` at once |
  | 429 | Waits for `Retry-After`; not counted as an attempt |
  | Not sent or uncertain | `retry_wait`, then about 5 s, 20 s, 1 min, 3 min and 10 min (±20%), plus any `Retry-After` |
  | 5 attempts used | `failed` |

  - Retries go through the `deliveries` table, not the queue.
  - Every retry time is moved out of the campaign's quiet hours, so a retry never reaches a person at night.
  - Asking the provider about an uncertain message may happen during quiet hours, because nothing reaches the person.
- **Recovery:**
  - A message in `sending` for more than 120 s is treated as uncertain; its next attempt asks the provider first.
  - A message in `queued` for more than 300 s is queued again.
  - Claiming is atomic, so a duplicate job does nothing.
- **Horizon:** one supervisor per channel queue (`sms`, `email`), with up to 10 workers each.
- **Progress:** `GET /api/campaigns/{id}/deliveries/summary` gives message counts by status, per channel and in
  total. The review page polls it every second (D-14).

**Why:**
- The final check, the fixed recipient list and the message rows are written in one transaction. An approval
  therefore happens completely or not at all.
- With even spacing there is no per-second window, so a window that starts mid-second can never see twice the limit.
- Two layers: the dispatcher keeps the queues short and serves campaigns in order. The limiter right before the call
  is what holds the limit across every worker.
- A measured run on the development stack sent a campaign of 707 messages in about 20 seconds:
  - The mock provider was the bottleneck at about 30 messages per second per channel.
  - No second went over the limit.
  - The provider received every message exactly once.
  - Uncertain attempts were settled by the lookup.

---

## D-85: Monitoring, metrics and the dashboard

**Status:** Accepted · 2026-11-30

**Decision:**
- **Readiness** (`GET /health/ready`, no login, D-61):
  - 200 when the database and Redis answer, otherwise 503. Without them no request can be served.
  - The answer also reports Horizon (running, paused or inactive), the worker processes per queue and the scheduler.
    These only affect sending, so they do not make the application "not ready".
  - The scheduler counts as running when the dispatcher ran in the last 10 seconds. It records each run in the cache.
- **Metrics** (`GET /metrics`, D-46):
  - Prometheus text format, with `promphp/prometheus_client_php`.
  - Protected by a static bearer token, `METRICS_TOKEN`; without a configured token it answers nobody (D-61). The
    token is checked before anything that needs Redis.
  - When Redis or the database is down, it still answers with what it can read, and `scc_up` shows what is down.
  - What happens while sending is counted in Redis, so every worker adds to the same numbers. Recording never breaks
    sending.
    - provider requests by outcome, and their duration as a histogram
    - provider lookups by answer
    - time spent waiting for a send slot
    - messages queued by the dispatcher
  - The current state is read when Prometheus asks:
    - messages by channel and status
    - due messages not queued yet, and how long the oldest has waited
    - campaigns by status
    - queue lengths and worker processes per queue
    - when the scheduler last ran
    - LLM calls, tokens and waiting time from `llm_calls`
    - `scc_up` for the database, Redis, Horizon and the scheduler
  - Metric names start with `scc_`.
- **Prometheus server (D-57):**
  - The `prometheus` compose service (v3.16) scrapes `/metrics` every 5 seconds. Its UI is at http://localhost:9090.
  - The app service and Prometheus get the token from the same compose variable, `METRICS_TOKEN`. Its default is
    `local-metrics-token`; it can be set in the shell or in a `.env` file next to `compose.yaml`.
  - No Grafana.
- **Dashboard** (`GET /api/dashboard`, polled every second, D-14):
  - Per channel: messages sent per second over the last 10 seconds, against the sending limit, and all messages by
    status.
  - The readiness report above.
  - The latest 20 approved campaigns, with their messages by status per channel, why messages were not sent, and how
    many can be tried again.
  - Clicks, conversion and revenue come with click tracking (P4, D-47); the screen says so.
- **Trying failed messages again** (`POST /api/campaigns/{id}/retry-failed`, D-18):
  - Only messages that ran out of attempts because the provider did not take them or could not say. A rejected
    recipient, a text over its limit and a withdrawn consent are permanent and stay as they are.
  - They get a new round of attempts, starting outside the campaign's quiet hours. A message whose last attempt was
    uncertain is asked about first, so it is never sent twice (D-84).
  - A completed campaign goes back to `sending`; a cancelled one cannot be retried (`campaign_not_retryable`).
  - Available on the dashboard and on the campaign's sending card.

**Why:**
- Readiness depends only on what every request needs, so a stopped worker shows up in the report and in the metrics
  without taking the API down.
- A library keeps the Prometheus format and histogram rules right; Redis lets every worker add to one set of
  counters.
- Reading the current state from the database when Prometheus asks keeps it exact without extra bookkeeping.

---

## D-86: The Makefile stays; delivery is verified on a fresh clone

**Status:** Accepted · 2026-12-02

**Decision:**
- The Makefile stays as the short way to run the project: `make up`, `make down`, `make fresh`, `make test`,
  `make test-backend` and `make test-frontend`. Every target is a plain `docker compose` command, listed next to it in
  the README, for machines without `make` such as Windows.
- Before delivery the project is checked as a reviewer would get it (rule 6):
  - The repository is cloned into an empty folder and started with its own compose project name, so nothing of the
    development stack is reused.
  - `make -n` runs in a container to show that every target parses and runs the documented command.
  - The `make test` commands run on the fresh clone, followed by the demo walkthrough in a browser.
- The deliverable is the `main` branch, merged from `develop` at the end (Git workflow).

**Why:** A reviewer on Linux or macOS uses `make`; one on Windows uses the same commands without it. A fresh clone
finds what a used development stack hides: a file missing from git, a migration that only works on old data, a
first-start step that fails.

---

## D-87: The brief can be edited after creation; a manual rule edit clears the assumptions

**Status:** Accepted · 2026-12-03

**Decision:**
- "Kuralı düzenle" on the audience step also makes the brief editable.
- **A changed brief:** saving it has Claude read a new rule, assumptions and link from it. The brief is stored only
  together with that rule, so the two always describe each other; if generation fails, the old brief and rule stay.
  - API: `POST /api/campaigns/{id}/segment/generate` takes an optional `brief` (10–2000 characters, as on creation).
  - Hand edits to the rule, made now or before, are replaced; the UI asks for confirmation first.
  - The time of the change is kept in `campaigns.brief_updated_at`.
- **Only the rule changed:** the rule is stored as before, and Claude's assumptions are cleared. The UI says that they
  were removed because they described the earlier rule.
- **Content written before a brief change** is kept. The campaign API marks it with `brief_changed`, and the content
  step shows a warning on it until it is regenerated or edited and saved. The approval check runs the limits again as
  before (D-80).
- Until approval only; after approval the brief cannot change either (D-84).

**Why:**
- The assumptions describe the rule Claude wrote. After a manual edit they would describe a rule that no longer
  exists, and the content prompt would pass them to Claude as the approved reading of the brief (D-80).
- Reading the rule from the new brief keeps the brief, the rule and the assumptions consistent.
- Deleting or rewriting content automatically would lose the marketer's edits and cost LLM calls; a warning leaves the
  decision with the marketer.

---

## D-88: Screen layout: a side panel, tabs for channels and a bottom action bar

**Status:** Accepted · 2026-12-03

**Decision:**
- The page is up to 1280 px wide (was 960 px), so a step can show two columns on a desktop.
- From 1024 px a step has a main column and a 360 px side panel that stays in view while the page scrolls: the audience
  size in step 2, the approval or the sending status in step 4. Below 1024 px the panel follows the main column.
- Every wizard step puts its buttons in one bar at the bottom of the screen (`StepActionBar`). The way on is the large
  main button with an icon; the other buttons are secondary.
- Step 3 shows one tab per channel instead of stacked cards. Each tab is marked as saved, unsaved or missing. Hidden
  tabs stay mounted, so their edits, a running generation and the unsaved-change warnings survive switching. The link
  target is a single row above the tabs.
- Icons come from `@element-plus/icons-vue`, which was already a dependency.

**Why:** The marketer had to scroll two to three screens on the content and review steps, and the approval button was
below the first screen. Measured on a 1536×770 screen: content 1862 px → 770 px, review 1473 px → 970 px, and the approval
is visible on load.

---

## D-89: Theme: one lively orange accent

**Status:** Accepted · 2026-12-03

**Decision:**
- The look takes its cue from Trendyol's design language without copying it: no Trendyol name, logo or layout.
- One accent colour, `#f27a1a`, marks what needs attention: main buttons, the selected channel, the active tab, links
  and key numbers. Everything else is neutral: a light grey page (`#f4f5f7`), white cards without a frame and with a soft,
  wide shadow, 16 px corners on cards and 8 px on controls, card titles without a dividing line, statuses as pills.
  Rule conditions are soft grey rows with an orange marker instead of framed boxes.
- The step bar is the app's own: done steps are filled orange with a check, the current one has an orange ring, and a
  step the campaign can open is a button that highlights on hover, without an underline.
- Warnings use amber (`#e0a100`) instead of Element Plus's orange-yellow, so a warning never looks like the accent.
  Channel tags are neutral grey.
- The mock provider's inbox uses the same colours, cards and buttons. It copies the values into its own page, because
  the provider uses nothing of the application (D-44); there the email badge is blue so it stays apart from the accent.
- Everything is set through Element Plus's CSS variables in one file, `frontend/src/assets/theme.css`; the screens have
  no colours of their own.
- Button text on the orange stays white. Its contrast is 2.8:1, below the 4.5:1 of WCAG AA; a deeper orange (`#c2410c`,
  5.2:1) and dark text on the orange (about 6.5:1) were offered, and the project owner chose the lively orange with white
  text for its look.

**Why:** The marketer should find the main action at a glance: with a single accent it is the one orange thing on the
screen. Keeping the theme in variables makes a later change one file.

---

## D-90: Who did not get a campaign is listed on the sending dashboard

**Status:** Accepted · 2026-12-04

**Decision:**
- On the dashboard, failed counts are red and a campaign's "Gönderilemeyenler" box is a red button. It opens a list of
  the messages that failed after their attempts or were skipped (D-85): the recipient's name, the address of that
  channel, the channel, the reason, the number of attempts and the time, the latest first, 20 per page, filterable by
  channel. On a phone the list fills the screen.
- API: `GET /api/campaigns/{id}/deliveries/not-sent` with optional `channel` and `page`. The reason is a code the UI
  turns into text (D-56).
- The "Kampanyayı aç" button sits at the bottom left of every campaign card.
- **Changed (2026-12-04):** the campaign card was redesigned to be calmer. The result is shown as large numbers with
  small coloured dots (green sent, red not sent, grey cancelled, orange pending), and the red box became a single line
  at the card bottom ("N mesaj gidemedi", with the reasons below it) that opens the same list. "Kampanyayı aç" is a
  link at the bottom right.
- **Changed (2026-12-04):** the SMS and Email cards at the top show a ring of the channel's results (sent, not sent,
  cancelled, pending, in the same colours) with the share of settled messages that were sent in its middle. The
  audience card of the audience screen shows, for each channel, a ring of the share of the audience that allows it.
  The sending card of the review screen shows the same ring per channel, and each campaign card on the dashboard one
  ring of the whole campaign in place of the progress bar. The rings are plain SVG; no chart library was added.

**Why:** The counts said how many messages did not go out, but not to whom. The marketer needs the people to follow up
or to fix their addresses. The list is read on demand, so the dashboard's polling stays as light as before (D-14).

---

## D-91: Richer seed data: 5,000 customers, 184 products, personas and gender

**Status:** Accepted · 2026-12-04

**Decision:**
- The seed creates 5,000 customers by default (`SEED_CUSTOMERS`, D-49). Tests pin it to 500 in `phpunit.xml`.
- 184 products from DummyJSON (D-66), every one with a CDN image, spread over the same 7 categories; cars and
  motorcycles are left out. The catalog, the schema sent to Claude and the screens do not change.
- Customers get a gender (`customers.gender`: `female` / `male`), drawn together with the first name. It is a catalog
  attribute (D-68) with `in` / `not_in`, so a brief like "kadın müşteriler" becomes a rule. The prompt asks Claude to
  add it only when the brief names a gender; the fake LLM recognizes "kadın" and "erkek". The UI shows Kadın / Erkek.
- Every customer gets a behavior persona: random browsing (as before), inactive, window shopper, several products left
  in the cart in the last 30 days, cart partly bought, cart fully bought, the same product carted again and again,
  loyal buyer, quiet for the last 60 days, one-category shopper, expensive product left in the cart.
- A test checks that the seed produces these cases. With 5,000 customers the seed writes about 77,000 events and
  7,200 orders in about 30 seconds.
- Resetting a running database also wipes the provider's own database (D-83):
  `php artisan db:wipe --database=provider --force` before `php artisan migrate:fresh --seed --force`.

**Why:** The marketer wants to try campaigns on realistic cases: carts with several products, partly bought carts,
customers who went quiet, gender-specific offers. 500 customers and 65 products were too thin for that.

---

## D-92: The campaign's offer is shown on the email's product cards

**Status:** Accepted · 2026-12-04

**Decision:**
- A campaign has an offer on its products: none, a percentage off (`percent`, 1-90) or "buy X, pay for Y"
  (`buy_x_pay_y`, X at most 10, Y smaller than X). It is stored on the campaign (`offer_type`, `offer_percent`,
  `offer_buy`, `offer_pay`), next to the link target (D-79), not in the content fields, which are texts only.
- Claude reads it from the brief together with the rule and the link: the segment answer gets a fourth field, `offer`
  (D-74). The prompt asks for an offer only when the brief cuts product prices; free shipping or an amount off the
  order is no offer. An invalid offer is repaired like the rule (D-40). The fake LLM recognizes "%N" and "N al M öde".
- The marketer changes it on the content screen in an "İndirim" row under the link (`PUT /api/campaigns/{id}/offer`).
  Like the link, it is locked at approval (D-84) and the texts are not rewritten; they say the offer in their own words.
- The email's product cards show it (template `email-v4`, D-41): a percentage shows the old price struck through, the
  discounted price and a "%N" badge on the image; "buy X, pay for Y" shows a diagonal ribbon ("3 AL 2 ÖDE") on the
  image's top right corner and the normal price. A mail client that ignores positioning shows the badge above the image.
- Preview, approval check and sending use the same renderer with the campaign's offer (D-31).

**Why:** The marketer wants the recipient to see the saving on the products themselves, not only in the text. A
structured offer is needed for that; reading it from the brief keeps the flow automatic, and the row on the content
screen lets the marketer correct it.

---

## Open topics

None at the moment.
