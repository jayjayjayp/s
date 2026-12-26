/* Run before every push: node tools/check-page-order.js
   A work's page is built in one place (buildPage in index.html), the same for every work and every language.
   This checks that, in that place, the making of is the last thing added to the page, that the credits come before it,
   and that the installation views sit between the two. It fails (exit 1) otherwise. */
const fs = require('fs');
const s = fs.readFileSync(__dirname + '/../index.html', 'utf8');
const a = s.indexOf('function buildPage('); if (a < 0) { console.log('buildPage not found'); process.exit(1); }
const body = s.slice(a, s.indexOf('\nfunction ', a + 20));
const at = k => body.indexOf(k);
const film = at("filmBox("), cred = at("section('cred')"), views = at("section('views')"), making = at("section('making'");
const errs = [];
if (cred < 0 || making < 0) errs.push('credits or making of not found');
if (film > cred) errs.push('the film comes after the credits');
if (views >= 0 && !(cred < views && views < making)) errs.push('installation views are not between the credits and the making of');
if (!(cred < making)) errs.push('the making of comes before the credits');
if (!/films\(w\)\.forEach\(f=>\{ if\(isMk\(f\)\) return;/.test(body)) errs.push('a film labelled Making of is no longer kept out of the films');
const mkFilm = at('films(w).filter(isMk)'); if (mkFilm < 0 || mkFilm < making) errs.push('a film labelled Making of is not added after the making of');
const after = body.slice(making); const end = after.indexOf('return p');
const tail = after.slice(0, end < 0 ? undefined : end);
const appends = (tail.match(/inn\.append(Child)?\(/g) || []).length;
const lastMaking = tail.lastIndexOf('inn.appendChild(s)');
if (tail.slice(lastMaking + 18).match(/inn\.append(Child)?\(/)) errs.push('something is added to the page after the making of');
if (errs.length) { console.log('FAIL: ' + errs.join('; ')); process.exit(1); }
console.log('ok: film, credits, installation views, making of (last), for every work and language (' + appends + ' making-of appends checked)');
