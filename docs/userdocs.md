# Clozemix question type — user guide

The **Clozemix** question type shows a passage of text with several
sub-questions embedded in it. Each embedded block, written between `{` and
`}`, is one sub-question — a short-answer, numerical or multiple-choice
question (single or multi-response). The question's total mark is the sum of
the sub-question marks.

```
The capital of France is {Paris | Berlin | Madrid}, and the capital of Japan is {Tokyo}.
```

This is how a student sees a question with a drop-down, a short answer,
multi-response checkboxes and a numerical gap, after submitting:

![A Clozemix question after submission, marked 3.5 out of 4](images/student-view.png)

There are two ways to write the embedded blocks:

- the **simple syntax** (recommended) — short, readable, type auto-detected;
- the **classic syntax** — the original Cloze syntax, still fully supported.

Both can be mixed in the same question text. Blocks are numbered in order of
appearance (`{#1}`, `{#2}`, …).

---

## Quick start

1. In the question bank, choose **Add a new question → Clozemix**.
2. Give the question a **name** and type the passage into **Question text**,
   embedding blocks such as `{Paris | Berlin}` where the blanks go. The
   field opens in the normal rich-text editor; use the
   **Cloze source editor** button above it to switch to a source view with
   completion and checks as you type — see
   [The source editor](#the-source-editor-intellisense) below.
3. Optionally add **general feedback** (shown after answering) and hints.
4. Press **Decode and verify the question text** to check the blocks parse
   as you intended — each sub-question is listed with its type, answers,
   marks and feedback.
5. **Save** the question. If a block is invalid, an error message explains
   what to fix.

> **Editing a question that is already used in a quiz:** adding, deleting,
> reordering or re-typing sub-questions will break existing attempts. Moodle
> warns you and asks for confirmation. When editing live questions, change
> wording only and keep the same blocks in the same order.

---

## The source editor (IntelliSense)

The **Question text** field opens in the normal rich-text (HTML) editor.
A **Cloze source editor (CodeMirror)** button above the field toggles to a
plain-text source view with help built in; the button then offers the
**Rich-text (HTML) editor** to switch back. Both views edit the same
underlying text, so you can format with the rich editor and author the
`{…}` blocks in the source view. In the source view, type any HTML
formatting or `<img>` markup by hand. If JavaScript is unavailable there
is no toggle and the field behaves exactly as the standard editor —
saving is unaffected either way. The **? help icon** next to the
Question text label summarises the source-editor features.

The rich-text view, with the **Cloze source editor (CodeMirror)** button
above it:

![The rich-text editor with the Cloze source editor button](images/rich-text-view.png)

The same text in the source view, with line numbers and the **{ } Insert
gap** / **Edit gap** button:

![The CodeMirror source view showing four gaps](images/source-editor.png)

### Completion

Suggestions appear as you type; press **Ctrl+Space** to force them, and
**Tab** (or Enter/click) to accept the highlighted one. What is offered
depends on where the cursor is:

| Cursor position | Suggestions |
|---|---|
| Outside any block, after typing `{` | Block templates: short answer `{…}`, multiple choice `{… \| …}`, `{2 pts: …}`, `{checkboxes: …}`, and a classic `{1:MC:=…~…}` block. Accepting a template leaves tab-stops — press **Tab** to jump from the first answer to the next |
| Start of a block (`{s…`) | `2 pts:` and the simple-syntax keywords (`sa`, `num`, `mc`, `case`, `shuffled`, `dropdown`, `vertical`, `horizontal`, `checkboxes`) in any letter case, each with a one-line explanation |
| After `{1:` (classic shape) | The classic type codes (`MC`, `MCV`, `MCVS`, `SAC`, `MR`, …) with explanations |
| At the start of an answer (after the keyword/type colon, `{` or a separator) | `=` correct-answer prefix, `50%` and `-25%` partial/negative credit, `*` catch-all, `#` per-answer feedback, and `±` tolerance |

![Completion pop-up listing the keywords after typing an opening brace](images/completion.png)

### Insert / Edit gap

In the source view, the **{ } Insert gap** button (or **Alt+Enter**) opens
a form for building one gap without typing the syntax. The button label
follows the cursor:

- With the cursor **inside a block** (or just after its `}`) the button
  reads **{ } Edit gap**. The form loads that block, and **Update**
  replaces it.
- Elsewhere it reads **{ } Insert gap**, and **Insert** adds a new block at
  the cursor. Selected text becomes the first answer.

Inserting a numerical gap with a tolerance and a partial-credit answer:

![The Insert gap form for a numerical gap](images/insert-gap.png)

Editing an existing multiple-choice gap, with feedback added to two answers:

![The Edit gap form loaded from an existing block](images/edit-gap.png)

The form has fields for the type (multiple choice, multiple response, short
answer or numerical), the layout, shuffling, case sensitivity and marks, plus
**Gap width** and **Placeholder text** where they apply (see
[Placeholder text and gap width](#placeholder-text-and-gap-width)). Each
answer row has a grade (correct, 50%, incorrect or another percentage),
feedback, and a tolerance for numerical answers. Use the arrow buttons to
reorder answers. **Syntax** chooses simple or classic output, and **Result**
shows the exact block that will be written. The form keeps the syntax of the
block you are editing. In simple syntax it writes only the keywords and
`=`/`%NN%` prefixes the defaults need.
Empty answer rows are dropped. The form checks answers before saving, so a
block with no correct answer or a non-numeric numerical answer is not
written.

### Hover documentation

Hover the mouse over a keyword (`case`, `shuffled`, …), over `pts`, or
over a classic type code (`MCVS`) to see what it does.

### Inline checks

Likely mistakes are underlined while you type — hover an underline for
the explanation:

- unclosed `{` with no matching `}`
- unknown classic type code (e.g. `{1:ZZZ:…}`)
- unknown keyword in a keyword prefix (e.g. `{case frobnicate: …}`)
- duplicated or conflicting keywords (`{vertical horizontal: …}`, `{sa num: …}`)
- an empty answer (`{Paris || Berlin}`)
- answers that look comma-separated (`{London,Paris,Berlin}`) — use `|`
  between answers (a bare comma list of 3+ items is a red error; a single
  comma is a yellow warning, since commas also occur inside answers)

![A red underline under a comma-separated answer list, with its hover message](images/inline-check.png)

These checks are advisory only: the server still parses and validates on
**Decode and verify** and on save, and its messages win if the two ever
disagree.

---

## The simple syntax

```
{ [N pts:] [keywords:] answer | answer | answer }
```

Everything except the answers is optional:

| Element | Meaning | Example |
|---|---|---|
| `N pts:` | Marks for this sub-question (integer; default 1) | `{2 pts: Paris \| Berlin}` |
| keywords | Words (any letter case) that force type/layout, ending with `:` | `{vertical: A \| B}` |
| `\|` | Separates the answers | `{Paris \| Berlin}` |
| `=answer` | Prefix: this answer is fully correct | `{=Paris \| Berlin}` |
| `NN%answer`, `%-NN%answer` | Prefix: partial (or negative) credit | `{%50%Paris \| =Berlin}` |
| `answer #feedback` | Feedback shown when this answer is chosen | `{Paris #Correct!}` |
| `*` | Catch-all answer (matches anything else) | `{sa: Paris \| *}` |

### Auto-detection (no keywords needed)

| What you write | Becomes | Correct answer(s) by default |
|---|---|---|
| One text item: `{Paris}` | Short answer | The item (1) |
| One numeric item: `{42}`, `{42 ±0.5}` | Numerical | The item (1) |
| Two or more text items: `{Paris \| Berlin}` | Multiple choice (drop-down) | **First item** (1), others 0 |
| Two or more numeric items: `{42 \| 43}` | Numerical | **All items** (1) |
| `{10:30}` | Short answer `10:30` | The item — a leading `10:` is *not* read as a mark, because marks require the word `pts` |

### Keywords

Keywords go after the optional mark, end with `:`, and are
**case-insensitive** — `sa`, `SA` and `Sa` are all equivalent.
They can be combined, e.g. `{2 pts shuffled vertical: …}`.

| Keyword | Effect |
|---|---|
| `sa` | Force short answer (all items correct by default) |
| `num` | Force numerical |
| `mc` | Force multiple choice, single response (also for numeric choices) |
| `case` | Short answer is case-sensitive |
| `shuffled` | Shuffle the choices |
| `dropdown` | Multiple-choice drop-down in the text (default) |
| `vertical` | Vertical radio buttons |
| `horizontal` | Horizontal radio buttons |
| `checkboxes` | Multi-response (several answers can be selected) |
| `size N` | Width of the answer box in characters, 1–100 (short-answer and numerical gaps) |
| `placeholder "text"` | Hint text shown in the empty answer box; for a drop-down it labels the empty choice (not for radio buttons or checkboxes) |

Examples:

```
{sa: Paris | Vienna}                       short answer accepting either spelling
{2 pts sa case: Paris}                     2 marks, case-sensitive short answer
{shuffled vertical: A | B | C}             vertical radio buttons, shuffled
{horizontal: A | B | C}                    horizontal radio buttons
{2 pts checkboxes: =Apple | =Banana | Burger}
                                           multi-response, 2 marks, Burger is a distractor
{mc: 10 | 20 | 30}                         numeric multiple choice (classic MC, not numerical)
{size 20: Paris}                           answer box 20 characters wide
{placeholder "one word": Paris}            hint shown in the empty box
```

### Placeholder text and gap width

`placeholder "text"` puts a hint in the empty answer box, for example the
kind of answer expected: `{placeholder "one word, check the spelling": Paris}`
or `{placeholder "2 decimal places": 3.14 ±0.005}`. The hint disappears when
the student types. In a drop-down, `{placeholder "Choose a capital": Paris |
Berlin}` labels the empty first choice instead of leaving it blank.

```
Pi to two decimal places is {size 6 placeholder "2 d.p.": 3.14 ±0.005}.
The capital of France is {placeholder "Choose a capital": Paris | Berlin | Madrid}.
The chemical symbol for sodium is {size 4 placeholder "symbol": Na}.
```

![Gaps showing placeholder hints in narrow boxes and a labelled drop-down](images/placeholder-width.png)

`size N` sets the width of a short-answer or numerical box to exactly N
characters: `{size 6: 3.14}`. Without it the box is sized to fit the
answers, with a little random padding so the width does not give the answer
away, and is widened to fit any placeholder text.

The two can be combined with marks and the other keywords in any order:

```
{2 pts size 8 placeholder "2 d.p.": 3.14 ±0.005}
```

- Write the placeholder in double quotes; use `\"` for a quote inside it.
  Curly quotes (`“…”`) also work. It can be up to 100 characters.
- `size` only applies to short-answer and numerical boxes, and placeholder
  text does not apply to radio buttons or checkboxes; using them there is an
  error.
- Both are simple-syntax features: the classic syntax has no place for
  them.

### Per-answer details

- **Fractions** — prefix an answer with `=` (100%), `NN%` (e.g. `50%`),
  `NN,NN%`, or a negative percentage (`%-25%`) to control credit per answer.
  Answers without a prefix use the defaults from the table above.
- **Feedback** — text after the first `#` is the feedback for that answer:
  `{Paris #the capital}`. To include a literal `#` or `|` in an answer,
  escape it: `\|`, `\#`, `\}`.
- **Numerical tolerance** — write `42 ±0.5` (or `42 +-0.5`). Without a
  tolerance the accepted error is 0.
- **`checkboxes:` behaviour** — with no explicit fractions every item is
  correct and shares the marks equally. As soon as you mark some answers
  with `=`, unmarked answers score 0 (use `%` fractions to control
  penalties for distractors).
- Items are trimmed of surrounding spaces, and a block can span several
  lines.

### Limitations of the simple syntax

- A **literal `{` inside a simple-syntax answer is not allowed** (use the
  classic syntax for such answers).
- Marks are **whole numbers** (`2 pts:`); decimal marks are not supported.
- Keywords must be **known** (any letter case); unknown or conflicting keywords
  (e.g. `vertical horizontal`, or `case` with multiple choice) produce a
  validation error.

---

## The classic syntax

The original Cloze block format is still supported exactly as before:

```
{mark:TYPE:answer~answer~answer}
```

- `mark` — optional integer before the first colon (e.g. `{2:MC:…}`;
  omitted means 1 mark, an explicit `0` makes the sub-question zero-weight).
- `TYPE` — one of the codes below (case-sensitive).
- Answers are separated by `~`, each may carry a fraction prefix (`=`,
  `NN%`), `#feedback`, and numerical answers may add `:tolerance`
  (e.g. `{1:NUMERICAL:=81:0.5}`).
- Escape literal separators in answers with `\~`, `\#`, `\}`.

| Type codes | Sub-question created |
|---|---|
| `NUMERICAL`, `NM` | Numerical |
| `SHORTANSWER`, `SA`, `MW` | Short answer (case-insensitive) |
| `SHORTANSWER_C`, `SAC`, `MWC` | Short answer (case-sensitive) |
| `MULTICHOICE`, `MC` | Multiple choice, drop-down |
| `MULTICHOICE_V`, `MCV` / `MULTICHOICE_H`, `MCH` | Multiple choice, vertical / horizontal |
| `MULTICHOICE_S`, `MCS` / `MULTICHOICE_VS`, `MCVS` / `MULTICHOICE_HS`, `MCHS` | As above, shuffled |
| `MULTIRESPONSE`, `MR` (+ `_H`, `_S`, `_HS` variants `MRH`, `MRS`, `MRHS`) | Multi-response (checkboxes) |

Example: `{1:MC:=Paris#Capital!~Berlin~Madrid}` is the classic equivalent of
the simple `{Paris #Capital! | Berlin | Madrid}`.

**Precedence:** a block that matches the classic syntax is always parsed as
classic, even if it contains `|` characters. The two grammars never clash:
classic blocks start with digits, a colon and an UPPERCASE type code, while
simple blocks start with a mark (`2 pts:`), keywords (any case), or a plain
answer.

---

## Mixing both syntaxes

One question text may freely combine blocks:

```
The {1:SA:=Seine} flows through {Paris | London}, whose tower is {2 pts: the Eiffel Tower | Big Ben}.
```

Sub-questions are numbered left to right regardless of syntax.

---

## Validation and troubleshooting

Saving (or pressing **Decode and verify**) checks every block. Common errors:

| Message | Likely cause |
|---|---|
| *(editor problem, not a validation message)* No “Cloze source editor” button above Question text, or no line numbers/suggestions in source view | JavaScript is disabled/failed, or a stale cached script is loaded — hard-refresh the page (`Ctrl+Shift+R`); an administrator can purge Moodle’s caches. The rich-text editor keeps working regardless |
| No completion suggestions appear | The cursor must be inside or just starting a `{…}` block (suggestions are suppressed inside HTML tags) — try **Ctrl+Space** to force the popup |
| “The question text must include at least one embedded answer” | No `{…}` block was recognised — check braces and keyword case |
| “This type of question requires at least 2 choices” | A multiple-choice block has only one answer (use `sa:` for short answers) |
| “This type of question requires at least 1 answers” | An answer is empty (e.g. `{Paris \| \| Berlin}`) |
| “There must be at least one answer that gives a score of 100%” | No answer is fully correct — the first multiple-choice answer has an explicit `0`/`%0%` prefix, or all fractions are partial |
| Unknown keyword “…” | A keyword prefix mixes a recognised keyword with an unrecognised word (e.g. `{case frobnicate: …}`) — fix or remove the extra word |
| Keywords “… ” cannot be combined | Conflicting keywords (two layouts, `case` with multiple choice, `sa` with `num`, …) |
| “The text … is not a valid embedded answer” | Empty item in a list, or a malformed block — re-check separators and escapes |
| “Answers must be a number or *” | A `num:` (or auto-detected numeric) block contains a non-numeric answer |

Text that matches **neither** syntax stays as literal text — for example a
stray `{` with no closing `}`, or `{#1}` placeholders. Beware the converse:
since the simple syntax accepts bare `{word}` blocks, literal curly-brace
text in prose (such as `{1,2,3}`) will be interpreted as a sub-question the
next time the question is saved or imported. An administrator can switch the
simple syntax off site-wide with the `qtype_clozemix/simple_syntax` config
setting (default on; there is no per-question switch).

**Multi-language text.** Tags of the *Multi-Language Content (v2)* filter
(`{mlang en}…{mlang}`, `{mlang other}…{mlang}`) are always left as text for
the filter and never become gaps, so translated question text works:

```
{mlang en}The capital of France is{mlang}{mlang de}Die Hauptstadt von Frankreich ist{mlang} {Paris | Berlin}.
```

Inside classic-syntax answers, write the tags with escaped closing braces,
for example `{1:MC:={mlang de\}Zylinder{mlang\}~{mlang de\}Quader{mlang\}}`.
The core *Multi-language content* filter's `<span lang="…" class="multilang">`
tags also work in the question text.

---

## Import and export

- **Moodle XML and Clozemix text-file import** accept both syntaxes; imported
  blocks go through the same parser and validation as the edit form.
- **Export** writes each sub-question's block back verbatim. A question
  written with the simple syntax therefore exports as simple syntax, and
  importing such an export **requires a site running this plugin version** —
  on an older site (without the simple parser) those blocks would be treated
  as literal text. Classic-syntax exports remain importable everywhere.
- Import and export work on a standard Moodle site; no changes to Moodle's
  own XML format are needed. The exported file stores the question text with
  its gaps in a `<clozemixquestiontext>` element. Files exported by older
  versions of the plugin, which keep the gaps in `<questiontext>`, still
  import.

---

## Converting a classic question to the simple syntax

Drop the type code, replace `~` with `|`, and keep any `=`, `NN%` and
`#feedback` prefixes:

| Classic | Simple |
|---|---|
| `{1:SA:=Paris}` | `{Paris}` |
| `{1:MC:=Paris~Berlin~Madrid}` | `{Paris \| Berlin \| Madrid}` |
| `{2:SAC:=Paris}` | `{2 pts sa case: Paris}` |
| `{1:NM:=81:0.5}` | `{81 ±0.5}` |
| `{1:MCVS:=A~B~C}` | `{shuffled vertical: A \| B \| C}` |
| `{2:MR:=Apple~=Banana~Cherry}` | `{2 pts checkboxes: =Apple \| =Banana \| Cherry}` |
| `{1:SA:%-25%Wrong#no~=Right}` | `{sa: %-25%Wrong #no \| =Right}` |

Full design rationale, edge cases and implementation notes are in
`plan_simple.md` in the plugin root.
