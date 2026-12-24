# Rebuilding the CodeMirror lazy bundle

`amd/src/codemirror-lazy.js` is a prebuilt AMD bundle of CodeMirror 6
(core editor + autocomplete + snippets + lint + hover — no language
dialects). It is committed because Moodle plugins have no npm build step.
Regenerate it when upgrading CodeMirror or changing the export list:

```bash
mkdir /tmp/cm-build && cd /tmp/cm-build
npm init -y
npm install @codemirror/state@6.7.6 @codemirror/view@6.44.5 \
    @codemirror/language@6.13.1 @codemirror/autocomplete@6.20.4 \
    @codemirror/commands@6.11.2 @codemirror/lint@6.9.8
```

`entry.js`:

```js
export {EditorState} from '@codemirror/state';
export {
    EditorView, keymap, hoverTooltip, lineNumbers, highlightActiveLine,
    highlightActiveLineGutter, drawSelection, dropCursor, rectangularSelection,
    crosshairCursor, highlightSpecialChars,
} from '@codemirror/view';
export {
    foldGutter, bracketMatching, indentOnInput, syntaxTree,
} from '@codemirror/language';
export {
    acceptCompletion, autocompletion, completionKeymap, closeBrackets,
    closeBracketsKeymap, snippet, snippetCompletion,
} from '@codemirror/autocomplete';
export {history, historyKeymap, defaultKeymap} from '@codemirror/commands';
export {linter, lintGutter} from '@codemirror/lint';
```

Bundle it (esbuild from any Moodle checkout's `node_modules/.bin`) and
wrap it as an AMD module named `qtype_clozemix/codemirror-lazy`:

```bash
/path/to/moodle/node_modules/.bin/esbuild entry.js --bundle \
    --format=iife --global-name=ClozeCmLazy --minify --outfile=bundle.js
{ echo '/* eslint-disable */';
  echo 'define("qtype_clozemix/codemirror-lazy", [], function() {';
  cat bundle.js;
  echo 'return ClozeCmLazy; });';
} > amd/src/codemirror-lazy.js
```

Then rebuild the AMD build files from the Moodle root and commit both:

```bash
grunt amd --root=question/type/clozemix
```

Update the versions in `thirdpartylibs.xml` to match whatever was
installed (`node_modules/@codemirror/*/package.json`).
