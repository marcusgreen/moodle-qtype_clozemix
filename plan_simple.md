# Plan: Simpler syntax for qtype_clozemix (backwards compatible)

> **Status (2026-12-24):** Step 1 (parser) is implemented in `questiontype.php`:
> brace scanner, `qtype_clozemix_parse_legacy_block()`,
> `qtype_clozemix_parse_simple_block()`, `qtype_clozemix_simple_parse_number()`,
> `qtype_clozemix_find_block_end()`, the `simple_syntax` kill-switch read (default on),
> `parseerrors` plumbing in `qtype_clozemix_validate_question()`, and 31 new unit
> tests. Full suite green (92 tests). Remaining steps are unchanged below.
>
> **Moodle 4.5+ compatibility** is in place: `version.php` requires/dependencies
> lowered to `2024100700`; test classes carry both PHPUnit annotations
> (`@covers`/`@dataProvider`, read by PHPUnit 9.6 on 4.5) and attributes
> (PHPUnit 11 on 5.x); `phpunit-4.5.xml` (validated against the PHPUnit 9.6 XSD)
> is the config to use on 4.5 (`php vendor/bin/phpunit -c phpunit-4.5.xml`).
> Verify on a real 4.5 instance (PHP 8.1) before claiming support.

## 1. Purpose

Add a **simpler, author-friendly syntax** for defining Cloze mix questions that can be
used instead of — or alongside — the existing embedded-answer syntax in the question
text. The new syntax must be **100% backwards compatible**: every question created with
the existing syntax must parse, save, edit, export and restore exactly as it does today.

## 2. Background: how clozemix works today

A clozemix question is a passage of text (stored with format `FORMAT_MOODLE`) in which
each `{...}` block defines one embedded sub-question (short answer, numerical or
multiple choice). On save, `qtype_clozemix_extract_question()`
(`questiontype.php`) replaces each block in the parent question text with a `{#N}`
placeholder, and stores each sub-question as a separate child question whose
`questiontext` is the **raw block, verbatim**.

Known consumers of the block syntax (all must keep working):

| Consumer | Where | Role |
|---|---|---|
| `qtype_clozemix_extract_question()` | `questiontype.php` | Main parser: edit form, `save_question()`, "Decode and verify" button, imports |
| `qtype_clozemix_validate_question()` | `questiontype.php` | Validates the extracted structure |
| `qtype_clozemix_edit_form::set_data()` | `edit_clozemix_form.php` | Rebuilds parsable text for *ancient* sub-questions whose stored text is empty (legacy output only) |
| XML export `writequestion()` | `question/format/xml/format.php` | Reassembles the text by replacing `{#N}` with the stored sub-question `questiontext` |
| XML import `import_clozemix()` | `question/format/xml/format.php` | Delegates to `qtype_clozemix_extract_question()` |
| Text format import | `question/format/clozemix/format.php` | Delegates to `qtype_clozemix_extract_question()` |
| Backup/restore | `backup/moodle2/restore_qtype_clozemix_plugin.class.php` | `after_execute_question()` re-runs the legacy regex on MC sub-questions to fix `shuffleanswers` |

Everything else (renderer, `question.php` engine methods, AMD JS, privacy provider,
cleanup task, `get_question_summary()`) works on the parsed sub-question objects, not on
the raw syntax, and is unaffected.

## 3. The existing (legacy) syntax — reference

```
The capital of France is {1:MC:=Paris#Capital!~Berlin~Madrid}.
                         └──────────┬───────────┘
                            one embedded block
```

Block grammar (implemented by the `CLOZEMIX_ANSWER_*_REGEX` constants):

```
{ [mark:] TYPE: alt ~ alt ~ alt }
```

* **mark** – integer, required colon (even if the author writes `{0:SA:...}`; the colon
  after the digits is structural). Default 1 when `0`.
* **TYPE** – one of 28 case-sensitive codes (13 distinct behaviours):
  `NUMERICAL|NM`, `MULTICHOICE|MC`, `MULTICHOICE_V|MCV`, `MULTICHOICE_H|MCH`,
  `SHORTANSWER|SA|MW`, `SHORTANSWER_C|SAC|MWC`, `MULTICHOICE_S|MCS`,
  `MULTICHOICE_VS|MCVS`, `MULTICHOICE_HS|MCHS`, `MULTIRESPONSE|MR`,
  `MULTIRESPONSE_H|MRH`, `MULTIRESPONSE_S|MRS`, `MULTIRESPONSE_HS|MRHS`.
  (The code encodes qtype + layout + shuffle behaviour.)
* **alt** – `[fraction]answer[#feedback]`, separated by `~`:
  * fraction: `=` (100 %), `NN%` / `NN,NN%` (negative allowed, e.g. `%-50%`), or absent (0)
  * answer: any text; numerical: `number[:abs_tolerance]`; `*` = catch-all
  * `#feedback` optional (a `#` preceded by `&` is not a separator, for HTML entities)
* **Escapes**: `\~`, `\#`, `\}`.

Pain points for authors:

1. The TYPE code is **mandatory** and hard to remember (28 codes, cryptic abbreviations
   like `MCHS`/`MWC`), even for the simplest case.
2. Layout, shuffle and case-sensitivity are encoded *inside* the type code.
3. `~` and `#` as separators force escaping in real answers (e.g. `C&#35;`).
4. No obvious default for "correct answer" — every alternative needs `=`/`NN%` for the
   question to validate.
5. The `mark:` prefix is confusing (it looks like part of the answer).

## 4. Goals / non-goals

**Goals**

* Minimal punctuation for the common cases (a few characters around the answers).
* Full expressiveness of the legacy syntax (marks, per-answer fractions, feedback,
  tolerance, layout, shuffle, case sensitivity, multi-response) via small, readable
  keywords.
* Both syntaxes coexist in one question text; order of `{#N}` placeholders = order of
  appearance (unchanged rule).
* Zero data migration, zero schema changes; stored questions need no upgrade.

**Non-goals**

* Changing the stored data model (parent + child questions + `question_clozemix`
  sequence stays).
* A visual/WYSIWYG editor UI (out of scope; syntax help + "Decode and verify" only).
* Changing the legacy syntax in any way.

## 5. Proposed simple syntax

### 5.1 Design principles

1. **Same outer braces** `{...}` — consistent with the `{#N}` placeholder the teacher
   already sees, and with the edit-form rebuild.
2. **No mandatory type code** — auto-detected from the answers.
3. **Readable lowercase keywords** for anything beyond the defaults (contrast: legacy
   codes are uppercase — case is the disambiguator, see §6.1).
4. **`|` separates answers** (more readable than `~`; legacy keeps `~`).
5. **Sensible correct-answer defaults** (see §5.3) so a minimal block validates.
6. Keep the familiar fraction prefixes (`=`, `NN%`, negative) and `#feedback`, so
   advanced questions migrate almost mechanically.

### 5.2 Grammar

```
simpleblock := '{' [marksegment] [keywordsegment] answerlist '}'
marksegment := INTEGER ('pts'|'points') ':'
keywordsegment := KEYWORD+ ':'            ; KEYWORD case-insensitive, order-insensitive, no duplicates
answerlist := item ('|' item)*
item := [fraction] text ['#feedback']
fraction := '=' | INTEGER%                ; same value syntax as legacy, incl. negative: %-25%
```

* Items are trimmed; the block may span multiple lines.
* **`{` is not allowed inside a simple-syntax answer** (no `\{` escape) — this rule is
  what makes the hybrid scanner unambiguous (see §6.1). Literal curly braces in a simple
  answer are a documented limitation; the legacy syntax still supports them.
* Escapes: `\|`, `\#`, `\}` (all three unescape to the literal character on parse).

### 5.3 Auto-detection and correct-answer defaults

When no type keyword is given:

| Answer shape | Detected type | Default fractions |
|---|---|---|
| exactly one item | `SHORTANSWER` — or `NUMERICAL` if the item is a number (optionally `±tol`) | 1 (or 1) |
| ≥ 2 items, **all** numeric (optionally `±tol`) | `NUMERICAL` | 1 for every item |
| ≥ 2 items, otherwise | `MULTICHOICE` single, drop-down, no shuffle | **first item = 1, rest = 0** |

Notes:

* Short answer with several equivalent answers is forced with `sa:`
  (`{sa: Paris | Vienna}`) — both items fraction 1.
* A numeric multiple-choice ("Which is largest? {mc: 10 | 20 | 30}") is forced with
  `mc:`. (Open question Q1: whether ≥2 numeric items should default to numerical as
  proposed — decided yes, but confirm.)
* `checkboxes:` (multi-response) with no explicit fractions: every item is correct and
  normalized to `1/n`, no penalty for wrong selections. If any explicit fraction is
  present, the legacy normalization/penalty logic applies unchanged.

### 5.4 Keywords (case-insensitive, after the optional mark, before the answers)

| Keyword | Effect | Valid with |
|---|---|---|
| `sa` | force short answer (all items fraction 1 by default) | single/multi item |
| `num` | force numerical | |
| `mc` | force multiple choice, single response | |
| `case` | case-sensitive short answer | `sa`/single item |
| `shuffled` | shuffle answers | MC family |
| `dropdown` / `vertical` / `horizontal` | MC layout (dropdown is the default); mutually exclusive | MC family |
| `checkboxes` | multi-response (multiple answers) | MC family |

Validation errors (new lang strings) for: unknown keyword; duplicate or conflicting
layout keywords; `case` with MC; `shuffled`/layout with non-MC; `num` with a
non-numeric item.

### 5.5 Mark

`{2 pts: Paris | Berlin}` — integer, same semantics as the legacy leading mark
(default 1). The word `pts` (or `points`) is **required** so that answers that start
with digits and a colon — e.g. a time `{10:30}` — are never misread as marks.
(Decimal marks stay out of scope, as in the legacy syntax.)

### 5.6 Per-answer options (parity with legacy)

* Fraction prefixes `=`, `NN%`, `NN,NN%`, `%-NN%` exactly as legacy.
* `#feedback` (first non-entity `#` starts feedback; `&#` stays literal).
* Numerical tolerance: `42 ±0.5` (ASCII fallback `+-0.5`), per item; no tolerance → 0.
  (The legacy `42:0.5` form is *not* used in simple syntax to avoid colon ambiguity;
  the legacy form still works in legacy blocks.)
* `*` catch-all works exactly as in the legacy syntax.

### 5.7 Examples (simple ⇄ legacy equivalent)

| Simple | Legacy | Meaning |
|---|---|---|
| `{Paris}` | `{1:SA:=Paris}` | SA, 1 mark, Paris correct |
| `{Paris \| Berlin \| Madrid}` | `{1:MC:=Paris~Berlin~Madrid}` | MC drop-down, Paris correct |
| `{42}` | `{1:NM:=42}` | Numerical |
| `{42 ±0.5}` | `{1:NM:=42:0.5}` | Numerical, ±0.5 |
| `{2 pts: Paris \| Berlin}` | `{2:MC:=Paris~Berlin}` | MC worth 2 |
| `{2 pts case: Paris}` | `{2:SAC:=Paris}` | SA, 2 marks, case-sensitive |
| `{sa: Paris \| Vienna}` | `{1:SA:=Paris~=Vienna}` | SA accepting either |
| `{case: Paris \| paris}` | `{1:SAC:=Paris~=paris}` | SA case-sensitive, both accepted |
| `{shuffled vertical: A \| B \| C}` | `{1:MCVS:=A~B~C}` | MC vertical, shuffled |
| `{horizontal: A \| B \| C}` | `{1:MCH:=A~B~C}` | MC horizontal |
| `{2 pts checkboxes: =Apple \| =Banana \| Cherry}` | `{2:MR:=Apple~=Banana~Cherry}` | Multi-response, 2 marks |
| `{10:30}` | `{1:SA:10:30}` | SA, answer `10:30` — in simple syntax the leading `10:` is *not* misread as a mark (hence the mandatory `pts` word, §5.5) |
| `{Paris #the capital}` | `{1:SA:=Paris#the capital}` | SA with feedback |
| `{sa: %-25%Wrong #no \| =Right}` | `{1:SA:%-25%Wrong#no~=Right}` | Partial-credit SA (needs `sa:` — two plain items would auto-detect as MC) |

Mixed text (sub-questions numbered in order of appearance):

```
... the {1:MC:=Apple~Banana} orchard ... and the {3 pts: Rome | Athens | Cairo} race.
```

### 5.8 Error handling

* A block that matches neither grammar is left as **literal text** (unchanged legacy
  behaviour for stray braces).
* A block whose content starts with a lowercase word followed by `:` where the word is
  not a keyword → explicit validation error `simpleunknownkeyword`. Trade-off: this
  heuristic can over-trigger on legitimate prose of the form `{word: ...}` (e.g.
  `{see Appendix B: for details}`), which then shows a fixable validation error instead
  of saving with literal text — judged acceptable since it draws attention to an
  ambiguous block.
* Empty items (`{Paris || Berlin}`) → existing `notenoughanswers` validation errors.
* `qtype_clozemix_validate_question()` is reused unchanged for all structural checks
  (at least one answer, a full-mark answer exists, MC needs ≥ 2 choices, numeric
  answers are numeric/`*`).

## 6. Backwards-compatibility strategy

### 6.1 Disambiguation: legacy-first, brace-scanning

The current `preg_match`-in-a-loop is replaced by a **left-to-right brace scanner**:

```
for each '{' in the text, in order:
    1. extend to the first unescaped '}' (unescaped = not preceded by '\')
       -> candidate block; if none found, stop
    2. try the legacy grammar (existing CLOZEMIX_ANSWER_REGEX, anchored on the block, /s)
       -> if it matches, parse with the existing code path, unchanged
    3. else try the simple grammar (no '{' allowed inside; see §5.2)
       -> if it matches, parse with the new parser
    4. else: literal text; continue scanning after this '{'
    splice matched block with '{#N}'
```

Why this is backwards compatible:

* **Legacy-first**: any block the legacy regex accepts is parsed exactly as today. The
  legacy code path (type initialisation, answer/fraction/feedback loops, MC
  multi-response normalisation, verbatim `wrapped->questiontext`) is not modified.
* **Case-based disjointness**: legacy blocks always match `{digits:UPPERCASETYPE:...}`
  (the `:` after the digits is structural), while simple blocks can only start with a
  number + `pts:`, lowercase keywords + `:`, or a bare answer. The two grammars never
  match the same block. (Mixed-case like `{Mc:...}` matches neither → error, never a
  misparse.)
* **Nested-brace case**: text like `{stray {1:SA:x}` is today "literal + legacy block";
  the scanner reproduces that (simple rejects content containing `{`; on failure the
  scan resumes *after* the opening brace, so the inner legacy block is still found).
* **Stray braces**: `{}` and unmatched `{` remain literal, as today.

### 6.2 No data migration, no schema change

* Sub-questions are stored as real child questions; the parent stores `{#N}`
  placeholders. The new syntax only changes how *new or edited* text is parsed.
* No DB upgrade step; existing questions are untouched until (and unless) re-edited.

### 6.3 Mixed syntax

Both grammars may appear in one question text (see §5.7). No question-level
"mode" is introduced; the setting in §6.5 is a site-wide kill switch only.

### 6.4 Edit-form round-trip

* "Decode and verify" (`qtype_clozemix_extract_question` on the form text) picks up the
  new syntax automatically; the per-subquestion "Question definition" field shows the
  author's block verbatim (including simple syntax), because `wrapped->questiontext`
  stores the raw matched block.
* `set_data()`'s fallback rebuild (only for ancient sub-questions with empty stored
  text) **keeps emitting legacy syntax** — safest for a first version. (Phase 2
  possibility, open question Q3: emit simple syntax when lossless.)

### 6.5 Kill-switch setting (risk control)

New plugin setting `qtype_clozemix_simple_syntax` (admin/site setting, **default ON**):
when disabled, `qtype_clozemix_extract_question()` parses legacy blocks only and
behaves byte-for-byte as today. This covers the one genuine behaviour-change risk —
existing question texts that contain *literal* `{word}` patterns (e.g. the math set
`{1,2,3}` in a sentence) which would start being interpreted as sub-questions the next
time the question is saved or imported. The setting lets an institution revert to the
old interpretation instantly. (Questions already saved with the simple syntax are not
affected while the setting is on; do not toggle it off mid-life of such questions —
documented.)

### 6.6 Import / export / backup

* **Text format import** (`qformat_clozemix`) and **XML import**
  (`import_clozemix`): delegate to `qtype_clozemix_extract_question()` → simple syntax
  works with **no changes**.
* **XML export**: `writequestion()` splices the stored sub-question `questiontext`
  (the author's verbatim block) back into the `{#N}` placeholders → simple-syntax
  questions export verbatim, and re-import on a current site works.
  **Caveat to document**: an export file *containing simple-syntax blocks* requires a
  site running this plugin version to import (older sites parse them as literal text).
  Legacy-syntax exports remain importable everywhere.
* **Backup/restore**: the restore plugin's `after_execute_question()` workaround
  re-runs the legacy regex on MC sub-questions to force `shuffleanswers = 0` when the
  stored block used a non-shuffled MC code. For simple-syntax blocks the regex simply
  does not match, which is harmless (the simple parser already stores the correct
  `shuffleanswers`), but Step 5 in §7 audits it and optionally extends it via a shared
  helper (`qtype_clozemix_block_is_shuffled()`) so the workaround keeps applying to
  simple-syntax non-shuffled MC blocks.

### 6.7 Audit of every consumer (done)

* Parser, validate, edit form, XML import/export, text import, backup/restore:
  covered above.
* `renderer.php`, `question.php`, `amd/src/feedback.js`, `classes/privacy/provider.php`,
  `classes/task/cleanup_duplicate_subquestions.php`, `db/*`: operate on parsed
  sub-question objects or plain row data — **no changes required** (verified by
  grep; the cleanup task only groups by `questiontext` equality).

### 6.8 Acceptance definition of backwards compatibility

1. The entire existing PHPUnit suite (`tests/question_type_test.php` including the
   `provider_qtype_clozemix_extract_questions` cases, `walkthrough_test.php`,
   `restore_test.php`, `question_test.php`, `upgrade_old_attempt_data_test.php`) and the
   Behat features pass **unmodified**.
2. For a corpus of legacy question texts, the new parser produces a byte-identical
   extraction (questiontext + all sub-question fields) to the current parser.
3. No DB upgrade step ships with this change.

## 7. Implementation plan

Work happens on a feature branch of this repository; all changes are inside
`question/type/clozemix` unless noted.

### Step 1 — Parser (questiontype.php)

* Keep `qtype_clozemix_extract_question($text)` signature and overall behaviour.
  Replace the `preg_match` loop with the brace scanner of §6.1.
* Extract the *existing* per-block legacy parsing into
  `qtype_clozemix_parse_legacy_block(string $block, stdClass &$wrapped): bool`
  (anchored `CLOZEMIX_ANSWER_REGEX` + the existing initialisation/answer loops,
  verbatim logic, incl. MC multi-response fraction fix).
* Add `qtype_clozemix_parse_simple_block(string $content, stdClass &$wrapped): bool`
  implementing §5 (mark, keywords, items, fractions, feedback, tolerance, escapes,
  auto-detection, defaults). It must produce exactly the same `$wrapped` field set as
  the legacy path (`qtype`, `defaultmark`, `single`, `shuffleanswers`, `layout`,
  `usecase`, `answer[]`, `fraction[]`, `feedback[]`, `tolerance[]`, plus the
  type-specific fields like `multiplier`/`units`/`instructions` for numerical).
* Add `qtype_clozemix_find_block_end(string $text, int $start): int` (first unescaped
  `}`) as a small helper.
* Read the kill-switch setting (cached per call) and skip the simple parse when off.

### Step 2 — Validation (questiontype.php + lang)

* Reuse `qtype_clozemix_validate_question()` as-is for structural errors.
* Add keyword-level checks (unknown keyword heuristic per §5.8, conflicts) in the
  simple parser, surfacing through the same `sub_N_*` error prefix mechanism.
* New lang strings in `lang/en/qtype_clozemix.php`, e.g.:
  `simpleunknownkeyword`, `simpleconflictingkeywords`, `simplebadmark`,
  `simpleincompatiblenum`, plus author-facing docs strings (§10).

### Step 3 — Edit form (edit_clozemix_form.php)

* No functional changes required. Verify: "Decode and verify" displays simple-syntax
  blocks in the per-subquestion definition fields (it will, verbatim).
* Keep `set_data()` legacy rebuild unchanged (§6.4).

### Step 4 — Plugin setting (db/upgrade.php + version.php)

* Add `qtype_clozemix_simple_syntax` (boolean, default 1) with a lang string;
  upgrade step in `db/upgrade.php`; bump `$plugin->version` in `version.php`
  (e.g. `2026122401`).

### Step 5 — Backup/restore audit (backup/moodle2/restore_qtype_clozemix_plugin.class.php)

* Confirm by test (restore a backup of a simple-syntax MC question, check
  `shuffleanswers`); if the workaround needs to apply to simple blocks, factor the
  "is this block shuffled?" decision into a shared helper used by both the parser and
  the restore plugin.

### Step 6 — Tests (see §9)

### Step 7 — Docs/help (see §10)

## 8. Ordered milestones

1. M1: scanner + legacy refactor; **entire existing suite green, extraction output
   byte-identical on a legacy corpus** (regression gate).
2. M2: simple parser + validation + lang strings; new unit tests green.
3. M3: setting + upgrade step; kill-switch test (off ⇒ identical to M1 behaviour).
4. M4: walkthrough + Behat + XML/text export-import round-trip tests.
5. M5: backup/restore audit; help text/docs; version bump; CI (phpcs, phpunit, behat).

## 9. Test plan

All in `tests/`, following existing conventions (PHPUnit data providers,
`advanced_testcase`, `test_question_maker` helpers).

**Unit — new data provider `provider_qtype_clozemix_extract_questions_simple`**
(in `question_type_test.php`, asserting qtype, defaultmark, answers, fractions,
feedback, tolerance, layout, shuffle, usecase):

* Single SA `{Paris}`; single numerical `{42}`; `{42 ±0.5}` (and `+-0.5`).
* MC `{Paris | Berlin | Madrid}` (first correct); `{sa: Paris | Vienna}` (both 1).
* Marks: `{2 pts: ...}`, `{2 points: ...}`.
* Keywords: `case`, `shuffled`, `vertical`, `horizontal`, `dropdown`, `checkboxes`
  (incl. MR default `1/n` normalisation and explicit-fraction penalty path).
* Fractions/feedback/wildcard: `=`, `30%`, `33,33%`, `%-25%`, `#fb`, `*`.
* `{10:30}` stays a single SA answer `10:30`.
* Escapes: `\|`, `\#`, `\}` inside items.
* Multiline blocks; HTML entity `&#35;` in an answer.
* Mixed text: legacy + simple blocks in one question, correct `{#N}` ordering.
* Legacy precedence: `{1:MC:Paris|Berlin}` parses as **legacy** (one answer
  `Paris|Berlin`), proving legacy-first.
* Literal/stray: `({1,2,3})` with kill-switch ON becomes a sub-question (documented
  behaviour) and with it OFF stays literal; `{` without `}` stays literal;
  `{stray {1:SA:x}` → literal + legacy block (regression of today's behaviour).
* Errors: unknown keyword, `vertical horizontal` conflict, `case` with MC, empty
  items, `num` with non-numeric.

**Regression**: run the unmodified existing provider/walkthrough/restore/attempt
tests; add a dedicated "legacy corpus" test that asserts new parser output is
identical to a snapshot taken with the pre-change parser.

**Round-trip**: extract a simple-syntax text → save via `save_question()` →
`load_question_data()` → re-run `set_data()`-style rebuild → re-extract → assert
structurally equal sub-questions.

**Walkthrough** (`tests/walkthrough_test.php`): create a question with simple syntax
via the form, start an attempt, grade a correct/partial/wrong response.

**Export/import**: PHPUnit test that exports a simple-syntax question to XML,
re-imports the file, and compares sub-question structure; same for the plain-text
format.

**Behat** (`tests/behat/add.feature`): new scenario "Create a Cloze question with the
simple syntax" (e.g. question text
`{2 pts: Paris | Vienna} is the capital of France.` → appears in bank; plus a broken
simple-syntax question corrected scenario).

**CI**: `php -l`, phpcs (Moodle standard), full PHPUnit, Behat — all green.

## 10. Documentation / author-facing help

* New lang strings + a help entry on the **Question text** field (standard question
  edit form help mechanism) describing both syntaxes side by side with the §5.7
  examples; the legacy syntax is presented as "full/advanced syntax", the new one as
  "quick syntax".
* Quick-reference table (simple ⇄ legacy) above becomes the in-app help content.
* Plugin README section (if/when one is added) and release/upgrade notes: what changed,
  the `{literal text}` reinterpretation caveat, the kill-switch setting, and the
  export-file version caveat (§6.6).
* Author migration note: converting a legacy block = drop the type code, replace `~`
  with `|`, keep `=`/`NN%`/`#`; e.g.
  `{1:MC:=Paris~Berlin~Madrid}` → `{Paris | Berlin | Madrid}`.

## 11. Open questions

* **Q1** — Default for ≥2 all-numeric items: numerical-all-correct (proposed) vs
  MC-first-correct. Proposed choice confirmed by the "which of these numbers"
  `mc:` escape hatch.
* **Q2** — Kill-switch default: ON (proposed, with documented caveat) vs OFF for the
  first release (stricter conservatism, slower adoption).
* **Q3** — Phase 2: have `set_data()`'s ancient-data rebuild emit simple syntax when
  the sub-question is losslessly expressible (nicer round-trip for legacy questions).
* **Q4** — Should the simple syntax also accept `~` as an item separator to make
  mechanical migration trivial? (Proposed: no — one separator per syntax.)
* **Q5** — Decimal marks (`1.5 pts:`) — currently excluded for parity with legacy.

## 12. Acceptance criteria (summary)

1. Every legacy question text extracts byte-identically to today (automated corpus
   test + full existing suite unmodified).
2. Simple-syntax questions can be created, decoded, edited, saved, regraded, exported
   (XML + text), imported, backed up and restored.
3. Mixed-syntax texts work; sub-question numbering is order-of-appearance.
4. Kill-switch off ⇒ behaviour identical to the released legacy-only parser.
5. CI green: phpcs, PHPUnit, Behat; version bumped; no DB migration required.
