# Plan: IntelliSense-style completion for the Clozemix editor

> **Status (branch `feature/intellisense-editor`):** M1–M4 implemented —
> trimmed CodeMirror bundle (`amd/src/codemirror-lazy.js`, see
> `docs/build-codemirror-lazy.md`), source editor with completion,
> snippets, hover and lint (`amd/src/editor.js` +
> `amd/src/cloze-context.js`). Deviation from §5: the question-text
> element is a plain **textarea** enhanced by CodeMirror (report_sql
> pattern) rather than a rich-editor toggle — clozemix texts are stored
> as `FORMAT_MOODLE` plain text, and this keeps form submit/save
> semantics identical. The rich-editor coexistence toggle is deferred.
> `report_sql` (in the mdl53pg
> install, `report/sql/amd/src/editor.js`) is the *reference
> implementation* showing what CodeMirror 6 can do; the goal here is the
> same treatment for **Clozemix syntax** in the clozemix question editor.

## 1. Purpose

Add IntelliSense-style authoring help to the Clozemix question-text editor:

1. **Context-aware completion** inside `{…}` blocks — marks, keywords,
   classic type codes, fraction prefixes, feedback/tolerance hints.
2. **Block templates (snippets)** for new sub-questions.
3. **Hover documentation** for keywords and classic type codes.
4. **Inline diagnostics** (squiggles) mirroring the server parser, instead
   of discovering errors only at “Decode and verify” / save time.
5. (Stretch) a **live outline** of the detected sub-questions while typing,
   replacing the Decode-and-verify round-trip.

The stored question format and the PHP parser (`questiontype.php`) do not
change: IntelliSense is an editing aid that only ever *inserts text*.

## 2. Current state in qtype_clozemix

- The question text is the standard Moodle rich-text **`editor` element**
  (`question/type/edit_question_form.php:238`, inherited by
  `qtype_clozemix_edit_form`). There is **no CodeMirror anywhere in the
  plugin** (`amd/src/` contains only `feedback.js` — popover init), and
  Moodle core ships no CodeMirror AMD module to reuse.
- Authors get feedback only from **Decode and verify** (server round-trip,
  `edit_clozemix_form.php:141-143`) which lists parsed sub-questions, and
  from validation errors on save (`qtype_clozemix_validate_question()`).
- The rules IntelliSense must mirror already exist server-side:
  block grammar and both syntaxes (`CLOZEMIX_ANSWER_REGEX`,
  `qtype_clozemix_parse_simple_block()`), keyword set
  (`CLOZEMIX_SIMPLE_KEYWORDS`, case-insensitive), mark rule (`N pts:`),
  fractions (`=`, `NN%`, `%-NN%`), `#feedback`, `±` tolerance, escapes.
- Passage/answer text frequently contains HTML (formatting, `<img>` in
  MC answers), and the stored format is `FORMAT_MOODLE`. This is the
  central integration constraint (see §7).

## 3. What report_sql demonstrates (the reusable pattern)

From `report/sql/amd/src/editor.js` (948 lines, CodeMirror 6):

- A **prebuilt lazy AMD bundle** (`codemirror-lazy.js`, ~611 KB) wrapping
  CM core, imported as `report_sql/codemirror-lazy`.
- `init(textareaId)` **replaces a textarea** with a CM editor, mirrors
  every change back into the hidden textarea (`EditorView.updateListener`),
  and builds even if the schema AJAX fails (keyword-only degradation).
- **Custom `CompletionSource`s** with i18n glosses as `detail`:
  alias columns with FK annotation/boost, `%%TOKEN%%` items with custom
  `apply` (cursor inside `()`), date-format tokens inside a token.
- Hand-rolled **hover tooltips** (the bundle doesn't export
  `hoverTooltip`, so they drive a positioned `<div>` from `mousemove`).
- Client-side mirror of server validation + a submit gate.
- Entry point: `$PAGE->requires->js_call_amd('report_sql/editor', 'init', […])`
  in the edit form; build via `grunt amd --root=report/sql`.

We copy the *pattern*, not the SQL content — and we must fix two things
report_sql leaves undocumented: how its lazy bundle is generated, and its
absence from `thirdpartylibs.xml`.

## 4. Proposed feature set

### 4.1 Completion contexts (the core work)

A pure-JS **context classifier** scans the doc up to the cursor: find the
last unclosed `{` (respecting `\}` escapes and skipping HTML tags), then
classify which *segment* of the block the cursor is in:

| Context | Detection | Suggestions |
|---|---|---|
| Outside any block | no unclosed `{` | Block templates only: `{…}` short answer, `{… \| …}` MC (first correct), `{2 pts: …}`, `{checkboxes: …}`, classic `{1:MC:=…~…}` |
| Block start, before any `:` | typing a mark/keyword/type | `2 pts:` / `pts:` templates; simple keywords (any case): `sa`, `num`, `mc`, `case`, `shuffled`, `dropdown`, `vertical`, `horizontal`, `checkboxes` — each with a one-line `detail` gloss |
| After `{digits:` (classic shape) | legacy-first rule | The 13 classic TYPE codes (`MC`, `MCV`, `MCHS`, `SAC`, `MR`, …) with glosses — offered *only* in this shape, mirroring server precedence |
| After the keyword/type `:` (answer zone) | — | `=` / `%` fraction prefixes, `*` catch-all, `#` feedback template; numeric hint `±0.5` when the block is numerical-shaped |
| Inside `%%…%%` | n/a | — (not a clozemix concept; listed to avoid confusion with report_sql) |

Each option carries `detail` from `core/str` lang strings (new
`keywordhelp*` / `typecodehelp*` strings), exactly like report_sql's
token glosses. Accepting a completion only inserts text — it can never
change how the server parses the question beyond what the author sees.

### 4.2 Snippets

Block templates with tab-stops (requires `snippet`/`snippetCompletion`
in the bundle, Phase 0): `{${1:Paris} \| ${2:Berlin}}`,
`{2 pts ${1:…} \| ${2:…}}`, classic counterpart.

### 4.3 Hover documentation

Replace the mousemove approach with CM `hoverTooltip` (bundled properly):
hover `case` → “Short answer is case-sensitive (classic SAC)”;
hover `MCVS` → “Multiple choice, vertical, shuffled”; hover `pts:` →
mark semantics. Content from the same lang strings as §4.1.

### 4.4 Inline diagnostics (lint)

Client-side linter mirroring parser rules with ranges in the source doc:
unbalanced `{`, unknown keyword in a keyword prefix, conflicting keywords,
empty answer item, block with digits-colon but unknown TYPE. These are
advisory only — the server parser remains authoritative on save, and the
linter must stay in sync via shared test cases (§6). Optional Phase 4b:
debounced server check reusing `qtype_clozemix_extract_question()` +
`qtype_clozemix_validate_question()` through a new AJAX endpoint,
returning source ranges directly (no compiled-SQL offset problem here).

### 4.5 Live outline (stretch)

A side panel listing detected sub-questions (type, mark, answers) updated
on edit — either from the client mirror parser or the debounced server
extract. This is the Decode-and-verify output, live. Only after 4.1–4.4.

## 5. Integration design

- **AMD module** `qtype_clozemix/editor` (`amd/src/editor.js`), wired from
  `qtype_clozemix_edit_form::definition_inner()` via
  `$PAGE->requires->js_call_amd(...)`, mirroring report_sql. It takes the
  question-text element id and replaces/enhances it, report_sql-style,
  with a hidden-textarea mirror so mform submit is unchanged.
- **Rich-editor coexistence (key decision, §7):** the field is currently
  Atto/Tiny. Preferred approach: a **"Cloze source" toggle** — the rich
  editor stays the default; a button swaps in the CodeMirror source view
  (shared hidden textarea, synced both ways on toggle). This keeps HTML
  authoring intact while giving block authors IntelliSense. Dropping the
  rich editor entirely is the fallback if the toggle proves fragile.
- **Bundle:** build a *trimmed* CM6 lazy bundle for this plugin only —
  core state/view, `basicSetup`, autocomplete, language support,
  `snippetCompletion`, `hoverTooltip`, `lint` — **not** report_sql's
  bundle (it carries five SQL dialects we don't need, and a qtype must
  not depend on an unrelated report plugin being installed). Pinned
  build script + `thirdpartylibs.xml` entry (CodeMirror, MIT) from day
  one, with size reported. `grunt amd` still compiles `editor.js`.
- **Code layout:** pure logic in `amd/src/cloze-context.js`
  (context classifier + option builders, no CM imports → Jest-testable);
  `editor.js` only wires CM. Lang glosses loaded lazily via `core/str`
  with English fallbacks, as report_sql does.
- **Kill-switch:** a plugin setting (default on) to disable the source
  editor enhancement, falling back to the stock rich editor — parallel
  to the existing `simple_syntax` config philosophy.

## 6. Phased implementation

1. **M1 — Foundations:** bundle build script + trimmed bundle +
   `thirdpartylibs.xml`; `editor.js` source-view toggle replacing the
   textarea with sync both ways; no completion yet. Verify: form
   save, Decode-and-verify, and cancel all behave identically.
2. **M2 — Completion:** `cloze-context.js` classifier + keyword/type-code
   sources with lang glosses; Jest unit tests for every context row in
   §4.1 (including classic-shape detection and HTML-tag bail-out).
3. **M3 — Snippets + hover:** block templates with tab-stops;
   `hoverTooltip` for keywords/type codes.
4. **M4 — Diagnostics:** client linter (§4.4); optional debounced
   server endpoint reusing the PHP parser/validator.
5. **M5 — Live outline (stretch)** and polish: theme (light/dark),
   keyboard/screen-reader pass over popups, `docs/userdocs.md` section,
   setting for the toggle default.

## 7. Open questions / risks

- **Rich text vs. source view:** how much do real clozemix authors rely on
  Atto/Tiny formatting and the file picker for images inside answers?
  The toggle design (§5) assumes "some, but blocks are typed as text";
  validate with a quick look at existing questions on a real site before
  M1 locks the UX. Completed HTML inside a block must not trigger
  completions (classifier bails inside `<…>`).
- **Bundle toolchain:** plugins have no npm CI step; committing the
  generated bundle + pinned script is the report_sql-proven approach —
  accept it consciously, with the regeneration command documented.
- **Sync bugs** between rich editor, CM view and hidden textarea are the
  main regression risk; M1 must include Behat coverage of
  type-in-source → toggle → save round-trips.
- **Parser mirroring drift:** the JS classifier/linter duplicates server
  rules; mitigate with shared fixture cases run in Jest and PHPUnit.
- **Accessibility:** CM completion popups inside an mform need a keyboard
  and screen-reader check (Tab must still accept completion without
  trapping focus — report_sql maps Tab→`acceptCompletion`).

## 8. Testing plan

- **Jest:** `cloze-context.js` — contexts from §4.1, classic-vs-simple
  shape detection, escapes (`\}`, `\|`), HTML bail-out, keyword-conflict
  cases mirroring `provider_qtype_clozemix_extract_questions_simple`.
- **Behat (JS):** open the Clozemix edit form, switch to source view,
  type `{sa` → accept completion → assert textarea/question-bank entry;
  broken block → lint squiggle present; toggle back to rich editor →
  content preserved.
- **PHPUnit:** unchanged parser suite stays green; endpoint tests only
  if M4b is built.
- **Manual matrix:** Atto vs. TinyMCE installs, JS disabled (stock
  editor must work), existing questions with HTML/images round-tripped.

## 9. Acceptance criteria

1. Typing `{` in the source view offers block templates; `{sa`, `{2 p`
   and `{1:M` offer the right keywords/type codes with glosses, in any
   letter case; accepting inserts exactly the shown text.
2. Classic-shape blocks (`{1:MC…}`) get classic suggestions; simple
   blocks get simple ones — never mixed up (server precedence mirrored).
3. Unknown/conflicting keywords and unbalanced braces squiggle while
   typing; saving still validates server-side as today.
4. With JavaScript off, or the feature toggled off, the edit form is
   byte-for-byte the current rich-editor experience.
5. Bundle regenerates from a documented pinned command and is listed in
   `thirdpartylibs.xml`; Jest + Behat + PHPUnit green.
