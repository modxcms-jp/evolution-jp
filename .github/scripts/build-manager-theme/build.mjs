// daisyUI を使う管理画面の CSS を、src/ から作る。できた CSS はコミットする。
//   common: 全テーマ共通の部品（common/src/ → common/daisyui.css）
//   テーマの名前: テーマの配色（<テーマ>/src/ → <テーマ>/style.css）
//
// 準備: (cd .github/scripts/build-manager-theme && npm ci --ignore-scripts)
// 実行: node .github/scripts/build-manager-theme/build.mjs <common かテーマの名前>
// 確認: 同じコマンドに --check を付けると、書き出さずに、コミットしてある CSS と同じかを確かめる
import fs from 'node:fs';
import path from 'node:path';
import { spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const tool = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(tool, '../../..');
const args = process.argv.slice(2);
const check = args.includes('--check');
const theme = args.find(arg => !arg.startsWith('--'));
if (!theme || !/^\w+$/.test(theme)) {
    console.error('使い方: node build.mjs <common かテーマの名前> [--check]');
    process.exit(1);
}

const [entry, output] = theme === 'common' ? ['daisyui.css', 'daisyui.css'] : ['theme.css', 'style.css'];
const dir = path.join(root, 'manager/media/style', theme);
// プラグイン（daisyui）は CSS のある場所から探されるので、node_modules の隣に写してから作る
const work = fs.mkdtempSync(path.join(tool, 'node_modules/.build-'));
let css;
try {
    fs.cpSync(path.join(dir, 'src'), work, { recursive: true });
    const out = path.join(work, 'out.css');
    const run = spawnSync(
        process.execPath,
        [path.join(tool, 'node_modules/@tailwindcss/cli/dist/index.mjs'), '-i', path.join(work, entry), '-o', out],
        { cwd: work, encoding: 'utf8' }
    );
    if (run.status !== 0) {
        throw new Error(run.stderr);
    }
    css = fs.readFileSync(out, 'utf8');
} finally {
    fs.rmSync(work, { recursive: true, force: true });
}

// daisyUI 5.8.3 の接頭辞の処理は、小数（89.9999%）の小数点の後ろにも接頭辞を付けて壊す
css = css.replace(/(\d)\.d-(\d)/g, '$1.$2');
css = `/* src/ から作ったファイル。手で直さない（作り方は .github/scripts/build-manager-theme/build.mjs） */\n`
    + `/*! daisyUI | MIT License | https://daisyui.com */\n${css}`;

const target = path.join(dir, output);
if (check) {
    if (!fs.existsSync(target) || fs.readFileSync(target, 'utf8') !== css) {
        console.error(`${theme}/${output} が src/ と合いません。build.mjs で作り直してください`);
        process.exit(1);
    }
    console.log(`${theme}/${output} は src/ と同じです`);
} else {
    fs.writeFileSync(target, css);
    console.log(`${theme}/${output} を書き出しました（${css.length} 文字）`);
}
