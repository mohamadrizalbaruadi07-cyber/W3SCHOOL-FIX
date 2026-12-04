/* coba.js - editor "Coba sendiri" untuk materi.php
 * Bahasa: javascript, css, python (Pyodide), sql (sql.js), java (jalankan_java.php)
 */
(function () {
    'use strict';

    var editor = document.querySelector('.editor');
    if (!editor) return;

    var bahasa = editor.getAttribute('data-bahasa');
    var kode   = document.getElementById('kode');
    var btnRun = document.getElementById('btn-run');
    var btnRst = document.getElementById('btn-reset');
    var frame  = document.getElementById('hasil-frame');
    var teks   = document.getElementById('hasil-teks');

    var BATAS_WAKTU_JS = 5000;   // ms, untuk JavaScript
    var BATAS_BARIS    = 500;    // maksimal baris output yang ditampilkan

    /* ---------- tampilan hasil ---------- */
    function esc(s) {
        return String(s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function tampilTeks(isi, kelas) {
        frame.hidden = true;
        teks.hidden = false;
        teks.className = 'hasil-teks' + (kelas ? ' ' + kelas : '');
        teks.textContent = isi;
    }
    function tampilHTML(html) {
        frame.hidden = true;
        teks.hidden = false;
        teks.className = 'hasil-teks';
        teks.innerHTML = html;
    }
    function tampilFrame(html) {
        teks.hidden = true;
        frame.hidden = false;
        frame.srcdoc = html;
    }
    function potong(baris) {
        if (baris.length > BATAS_BARIS) {
            baris = baris.slice(0, BATAS_BARIS);
            baris.push('... (output dipotong, terlalu panjang)');
        }
        return baris;
    }
    function sibuk(ya) {
        btnRun.disabled = ya;
    }

    /* ---------- muat skrip eksternal sekali saja ---------- */
    var cacheSkrip = {};
    function muatSkrip(url) {
        if (!cacheSkrip[url]) {
            cacheSkrip[url] = new Promise(function (ok, gagal) {
                var s = document.createElement('script');
                s.src = url;
                s.onload = ok;
                s.onerror = function () {
                    delete cacheSkrip[url];
                    gagal(new Error('Gagal memuat pustaka dari internet. Periksa koneksi Anda.'));
                };
                document.head.appendChild(s);
            });
        }
        return cacheSkrip[url];
    }

    /* ---------- CSS / HTML ---------- */
    function jalankanCSS() {
        tampilFrame(kode.value);
        return Promise.resolve();
    }

    /* ---------- JavaScript (Web Worker, bisa dihentikan jika macet) ---------- */
    var kodeWorker = [
        'function fmt(v){',
        '  if (typeof v === "string") return v;',
        '  if (v === undefined) return "undefined";',
        '  if (typeof v === "function") return String(v);',
        '  try { return JSON.stringify(v); } catch (e) { return String(v); }',
        '}',
        'function kirim(){ postMessage({t:"log", v: Array.prototype.map.call(arguments, fmt).join(" ")}); }',
        'self.console = { log: kirim, info: kirim, debug: kirim,',
        '  warn: function(){ kirim.apply(null, ["[peringatan]"].concat([].slice.call(arguments))); },',
        '  error: function(){ kirim.apply(null, ["[error]"].concat([].slice.call(arguments))); } };',
        'onmessage = function(e){',
        '  try { (0, eval)(e.data); } catch (err) { postMessage({t:"err", v: String(err)}); }',
        '  postMessage({t:"done"});',
        '};'
    ].join('\n');

    function jalankanJS() {
        return new Promise(function (selesai) {
            var blob = new Blob([kodeWorker], { type: 'text/javascript' });
            var url = URL.createObjectURL(blob);
            var w = new Worker(url);
            var baris = [];
            var galat = '';
            var timer = setTimeout(function () {
                akhir('Waktu habis (' + (BATAS_WAKTU_JS / 1000) + ' detik). Mungkin ada perulangan tanpa akhir.', true);
            }, BATAS_WAKTU_JS);

            function akhir(pesan, adaGalat) {
                clearTimeout(timer);
                w.terminate();
                URL.revokeObjectURL(url);
                var hasil = potong(baris);
                if (pesan) hasil.push(pesan);
                if (!hasil.length) hasil = ['(program selesai, tidak ada output. Gunakan console.log untuk menampilkan hasil.)'];
                tampilTeks(hasil.join('\n'), (adaGalat || galat) ? 'galat' : '');
                selesai();
            }
            w.onmessage = function (e) {
                var d = e.data;
                if (d.t === 'log') baris.push(d.v);
                else if (d.t === 'err') { galat = d.v; baris.push(d.v); }
                else if (d.t === 'done') akhir('', false);
            };
            w.onerror = function (e) {
                e.preventDefault();
                baris.push(e.message || 'Terjadi kesalahan.');
                galat = 'ya';
                akhir('', true);
            };
            w.postMessage(kode.value);
        });
    }

    /* ---------- Python (Pyodide) ---------- */
    var PYODIDE_BASE = 'https://cdn.jsdelivr.net/pyodide/v0.26.4/full/';
    var pyPromise = null;
    function ambilPython() {
        if (!pyPromise) {
            pyPromise = muatSkrip(PYODIDE_BASE + 'pyodide.js')
                .then(function () { return loadPyodide({ indexURL: PYODIDE_BASE }); })
                .catch(function (e) { pyPromise = null; throw e; });
        }
        return pyPromise;
    }
    function jalankanPython() {
        tampilTeks('Memuat Python... (pertama kali agak lama)', 'redup');
        return ambilPython().then(function (py) {
            var out = [];
            py.setStdout({ batched: function (s) { out.push(s); } });
            py.setStderr({ batched: function (s) { out.push(s); } });
            return py.runPythonAsync(kode.value).then(function () {
                var hasil = potong(out);
                tampilTeks(hasil.length ? hasil.join('\n') : '(program selesai, tidak ada output.)');
            }).catch(function (e) {
                // tampilkan hanya bagian akhir traceback yang berguna
                var pesan = String(e.message || e).trim().split('\n');
                var ringkas = pesan.slice(-4).join('\n');
                var hasil = potong(out);
                hasil.push(ringkas);
                tampilTeks(hasil.join('\n'), 'galat');
            });
        });
    }

    /* ---------- SQL (sql.js / SQLite di browser) ---------- */
    var SQLJS_BASE = 'https://cdnjs.cloudflare.com/ajax/libs/sql.js/1.10.3/';
    var sqlPromise = null;
    function ambilSQL() {
        if (!sqlPromise) {
            sqlPromise = muatSkrip(SQLJS_BASE + 'sql-wasm.js')
                .then(function () { return initSqlJs({ locateFile: function (f) { return SQLJS_BASE + f; } }); })
                .catch(function (e) { sqlPromise = null; throw e; });
        }
        return sqlPromise;
    }
    var DATA_AWAL = [
        "CREATE TABLE siswa (id INTEGER PRIMARY KEY, nama TEXT, kelas TEXT, nilai INTEGER);",
        "INSERT INTO siswa VALUES",
        " (1,'Sari','X',85),(2,'Budi','X',72),(3,'Wati','XI',90),(4,'Joko','XI',65),",
        " (5,'Maya','XII',78),(6,'Rudi','XII',88),(7,'Lina','X',95),(8,'Andi','XI',70);"
    ].join('\n');

    function jalankanSQL() {
        tampilTeks('Memuat SQLite...', 'redup');
        return ambilSQL().then(function (SQL) {
            var db = new SQL.Database();
            try {
                db.run(DATA_AWAL);
                var hasil = db.exec(kode.value);
                if (!hasil.length) {
                    tampilTeks('Perintah berhasil dijalankan. (tidak ada data untuk ditampilkan)');
                    return;
                }
                var html = hasil.map(function (r) {
                    var kepala = r.columns.map(function (c) { return '<th>' + esc(c) + '</th>'; }).join('');
                    var isi = r.values.slice(0, BATAS_BARIS).map(function (b) {
                        return '<tr>' + b.map(function (v) {
                            return '<td>' + (v === null ? '<i>NULL</i>' : esc(v)) + '</td>';
                        }).join('') + '</tr>';
                    }).join('');
                    return '<div class="tabel-gulir"><table><thead><tr>' + kepala + '</tr></thead><tbody>' + isi + '</tbody></table></div>';
                }).join('');
                tampilHTML(html);
            } catch (e) {
                tampilTeks(e.message || String(e), 'galat');
            } finally {
                db.close();
            }
        });
    }

    /* ---------- Java (dikompilasi di server) ---------- */
    function jalankanJava() {
        tampilTeks('Mengompilasi dan menjalankan di server...', 'redup');
        return fetch('jalankan_java.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ kode: kode.value }),
            credentials: 'same-origin'
        }).then(function (r) {
            return r.json().catch(function () { return { ok: false, output: 'Respons server tidak valid (status ' + r.status + ').' }; })
                .then(function (d) { d.status = r.status; return d; });
        }).then(function (d) {
            if (d.status === 401) {
                tampilHTML('Silakan <a href="login.php">masuk</a> dulu untuk menjalankan kode Java.');
                return;
            }
            var baris = potong(String(d.output || '').split('\n'));
            tampilTeks(baris.join('\n'), d.ok ? '' : 'galat');
        });
    }

    /* ---------- tombol ---------- */
    var penjalan = {
        javascript: jalankanJS,
        css: jalankanCSS,
        python: jalankanPython,
        sql: jalankanSQL,
        java: jalankanJava
    };

    function jalankan() {
        if (btnRun.disabled) return;
        var fn = penjalan[bahasa];
        if (!fn) {
            tampilTeks('Bahasa "' + bahasa + '" belum didukung di editor ini.', 'galat');
            return;
        }
        sibuk(true);
        Promise.resolve().then(fn).catch(function (e) {
            tampilTeks(e && e.message ? e.message : String(e), 'galat');
        }).then(function () { sibuk(false); });
    }

    function reset() {
        kode.value = kode.defaultValue;
        frame.hidden = true;
        frame.srcdoc = '';
        teks.hidden = false;
        teks.className = 'hasil-teks redup';
        teks.textContent = 'Klik "Jalankan" untuk melihat hasil.';
        kode.focus();
    }

    btnRun.addEventListener('click', jalankan);
    btnRst.addEventListener('click', reset);

    kode.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) {
            e.preventDefault();
            jalankan();
        } else if (e.key === 'Tab' && !e.shiftKey && !e.ctrlKey && !e.altKey && !e.metaKey) {
            e.preventDefault();
            var s = kode.selectionStart;
            kode.setRangeText('    ', s, kode.selectionEnd, 'end');
        }
    });
})();
