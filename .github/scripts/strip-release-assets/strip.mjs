// 配布 zip に入れる JS・CSS から、コメントと空白だけを落とす（build-release-zip.sh が呼ぶ）。
//
// 実行: node strip.mjs <展開したフォルダー> <対象のパスを 1 行ずつ書いたファイル>
//
// グローバルの名前は変えない。esbuild が衝突を避けるため、一部のローカル名は変わる（el → el2 など）。
// undefined → void 0 などの書き換えもある。/*! ... */ のライセンスのコメントは残す。
// esbuild がエラーを返したファイル、落とした .js が構文エラーになったファイルがあれば、元のまま入れずに失敗する。
import fs from 'node:fs';
import path from 'node:path';
import { spawnSync } from 'node:child_process';
import * as esbuild from 'esbuild';

// ES モジュールの自動判定（require(esm)）が入っていない node では、esbuild の読み込みで分かりにくく落ちる
const [major, minor] = process.versions.node.split('.').map(Number);
if (major < 20 || (major === 20 && minor < 19) || (major === 22 && minor < 7) || major === 21 || major === 23) {
    console.error(`node ${process.versions.node} は古すぎます。node 20.19 以上、22.7 以上、24 以上が要ります（配布 zip を作るのに要ります）`);
    process.exit(1);
}

const [root, listFile] = process.argv.slice(2);
const targets = fs.readFileSync(listFile, 'utf8').split('\n').filter(Boolean);
let failed = 0;

for (const rel of targets) {
    const file = path.join(root, rel);
    const before = fs.statSync(file);
    const isCss = rel.endsWith('.css');
    try {
        const result = await esbuild.transform(fs.readFileSync(file), {
            loader: isCss ? 'css' : 'js',
            charset: 'utf8',
            minifyWhitespace: true,
            legalComments: 'inline',
        });
        for (const w of result.warnings) {
            console.warn(`esbuild 警告: ${rel}: ${w.text}`);
        }
        fs.writeFileSync(file, result.code);
    } catch (e) {
        failed++;
        console.error(`esbuild エラー: ${rel}\n${String(e).slice(0, 500)}`);
        continue;
    }
    // zip の日時は 2 秒刻み。zip コマンドは奇数の秒を切り上げるので、元の zip と同じ項目の日時になるよう切り捨てておく
    const mtime = Math.floor(before.mtimeMs / 2000) * 2;
    fs.utimesSync(file, mtime, mtime);
    if (!isCss) {
        const check = spawnSync(process.execPath, ['--check', file], { encoding: 'utf8' });
        if (check.status !== 0) {
            failed++;
            console.error(`落としたあとの構文エラー: ${rel}\n${check.stderr}`);
        }
    }
}

console.log(`strip-release-assets: ${targets.length} 件を処理、失敗 ${failed} 件`);
process.exit(failed ? 1 : 0);
