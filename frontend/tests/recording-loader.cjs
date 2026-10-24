// Transpile only the recording modules under test; no runtime dependency or server.
const fs = require('node:fs');
const path = require('node:path');
const Module = require('node:module');
const ts = require('typescript');
const root = path.resolve(__dirname, '..');

function load(relative, overrides = {}) {
  const filename = path.resolve(root, relative);
  const mod = new Module(filename, module);
  mod.filename = filename;
  mod.paths = Module._nodeModulePaths(path.dirname(filename));
  const normalRequire = mod.require.bind(mod);
  mod.require = (id) => {
    if (Object.hasOwn(overrides, id)) return overrides[id];
    if (id.startsWith('@/')) return load(`src/${id.slice(2)}.ts`, overrides);
    if (id.startsWith('.')) return load(path.relative(root, path.resolve(path.dirname(filename), `${id}.ts`)), overrides);
    return normalRequire(id);
  };
  const source = fs.readFileSync(filename, 'utf8');
  const output = ts.transpileModule(source, {
    compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022, jsx: ts.JsxEmit.ReactJSX },
    fileName: filename,
  });
  // Shadow integration env access inside tested modules with empty fixtures.
  // Provider, credential and HTTP dependencies are explicitly injected below.
  mod._compile(`const process = { env: Object.freeze({}) };\n${output.outputText}`, filename);
  return mod.exports;
}
module.exports = { load };
