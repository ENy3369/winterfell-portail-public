"""Tests de bout en bout, à lancer sur une copie de test, jamais sur le vrai site.
Usage : WF_PASS=... python3 tests/smoke.py http://192.168.1.10:8081
Comptes attendus : test_admin, test_membre (approuvés) et test_attente (en attente)."""
import http.cookiejar, json, os, re, sys, time, urllib.error, urllib.parse, urllib.request, uuid

BASE, PASS = sys.argv[1].rstrip('/'), os.environ['WF_PASS']
fails = []
PNG = bytes.fromhex('89504e470d0a1a0a0000000d4948445200000001000000010802000000907753de0000000c49444154789c63f8cfc000000301010018dd8db00000000049454e44ae426082')


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a): return None


class Client:
    def __init__(self):
        self.o = urllib.request.build_opener(NoRedirect, urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        self.csrf = ''

    def req(self, path, data=None, files=None, headers=None, csrf=True, method=None):
        h = dict(headers or {}); body = None
        if data is not None or files:
            data = dict(data or {})
            if csrf: data['_csrf'] = self.csrf
            if files:
                b = uuid.uuid4().hex; body = b''
                for k, v in data.items(): body += f'--{b}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode()
                for k, (n, c) in files.items(): body += f'--{b}\r\nContent-Disposition: form-data; name="{k}"; filename="{n}"\r\nContent-Type: image/png\r\n\r\n'.encode() + c + b'\r\n'
                body += f'--{b}--\r\n'.encode(); h['Content-Type'] = f'multipart/form-data; boundary={b}'
            else: body = urllib.parse.urlencode(data, doseq=True).encode()
        try: r = self.o.open(urllib.request.Request(BASE + path, body, h, method=method), timeout=60)
        except urllib.error.HTTPError as e: r = e
        raw = r.read(); t = raw.decode('utf-8', 'replace')
        m = re.search(r'name="csrf" content="(\w+)"', t)
        if m: self.csrf = m[1]
        return type('R', (), dict(code=r.status if hasattr(r, 'status') else r.code, text=t, raw=raw, h=r.headers, loc=r.headers.get('Location', '')))

    def login(self, user, pw=None):
        self.req('/connexion'); r = self.req('/connexion', {'username': user, 'password': pw or PASS})
        if r.code == 303: self.req('/')
        return r


def check(name, ok, info=''):
    print(('  ok   ' if ok else '  RATÉ ') + name + ('' if ok else f'   {info}'))
    if not ok: fails.append(name)


print('Sans connexion')
anon = Client()
for p in ['/', '/chat', '/membres', '/membres/1', '/videos', '/video/1', '/media/video/1', '/ecrits', '/martin', '/fichiers', '/admin', '/quiz', '/minecraft', '/media/doc/constitution']:
    r = anon.req(p); check(f'{p} renvoie à la connexion', r.code == 303 and r.loc == '/connexion', (r.code, r.loc))
check('API chat fermée', anon.req('/api/chat').code == 401)
for p in ['/config/config.php', '/app/auth.php', '/../config/config.php', '/%2e%2e/config/config.php', '/assets/../../config/config.php', '/storage/images/', '/.git/config']:
    r = anon.req(p); check(f'{p} inaccessible', 'winterfell_test' not in r.text and r.code != 200, r.code)

print('Comptes')
check('mauvais mot de passe refusé', Client().login('test_membre', 'faux').code == 200)
r = Client().login('test_attente'); check('compte non validé refusé', r.code == 200 and 'validation' in r.text)
m, a = Client(), Client()
check('ancien mot de passe accepté', m.login('test_membre').code == 303)
m2 = Client(); check('accepté aussi après conversion', m2.login('test_membre').code == 303)
check('connexion admin', a.login('test_admin').code == 303)
check('formulaire sans jeton refusé', m.req('/martin', {'phrase': 'x'}, csrf=False).code == 403)
b = Client(); codes = [b.login('cible_inconnue', 'x').text for _ in range(10)]
check('essais en série bloqués', 'Trop d' in codes[-1])
n = Client(); n.req('/inscription'); name = 'test_' + uuid.uuid4().hex[:6]
check('mauvaise réponse à la question refusée', n.req('/inscription', {'username': name, 'password': PASS, 'captcha': '3'}).code == 200)
check('inscription', n.req('/inscription', {'username': name, 'password': PASS, 'captcha': '0'}).code == 303)
page = a.req('/admin').text; i = re.search(name + r'</strong>.*?name="id" value="(\d+)"', page, re.S)
check('demande visible par l\'admin', bool(i))
check('membre simple bloqué sur /admin', m.req('/admin').code == 403 and m.req('/admin', {'id': i[1], 'do': 'approve'}).code == 403)
a.req('/admin', {'id': i[1], 'do': 'approve'}); check('connexion après validation', n.login(name).code == 303)
a.req('/admin', {'id': i[1], 'do': 'rights', 'muted': '1'}); check('membre muet bloqué dans le chat', n.req('/api/chat', {'message': 'x'}).code == 403)
a.req('/admin', {'id': i[1], 'do': 'password'}); tmp = re.search(r'provisoire de \S+ : (\S+)', a.req('/admin').text)
check('mot de passe réinitialisé', bool(tmp) and n.req('/').code == 303 and n.login(name, tmp[1]).code == 303)
check('suppression réservée aux admins', m.req('/admin', {'id': i[1], 'do': 'delete', 'retyped': name}).code == 403)
a.req('/admin', {'id': i[1], 'do': 'delete', 'retyped': name + 'x'}); check('pseudo mal retapé : compte gardé', a.req('/membres/' + i[1]).code == 200)
a.req('/admin', {'id': i[1], 'do': 'delete', 'retyped': name})
check('compte supprimé', a.req('/membres/' + i[1]).code == 404 and n.req('/').code == 303 and n.login(name, tmp[1]).code != 303)

print('Toutes les pages')
someone = re.search(r'href="(/membres/\d+)"><(?:img|span) class="avatar "', m.req('/membres').text)[1]
for c, who, pages in [(m, 'membre', ['/', '/?annonces=toutes', '/videos', '/videos/1', '/video/1', '/chat', '/membres', someone, '/profil', '/fichiers', '/ecrits', '/ecrits/4', '/martin', '/quiz', '/minecraft', '/minecraft/mandats']),
                      (a, 'admin', ['/', '/admin', '/admin/videos', '/admin/questions', '/ecrits/mes-textes', '/ecrits/nouveau', '/minecraft/mandats'])]:
    for p in pages:
        r = c.req(p); check(f'{who} {p}', r.code == 200 and '</html>' in r.text and not re.search(r'(Warning|Notice|Fatal error)</?b?>?:', r.text), r.code)
check('page inconnue : 404', m.req('/nimporte').code == 404)
for o, w in [('/saison.php?id=1', '/videos/1'), ('/login.php', '/connexion'), ('/writer/view.php?id=4', '/ecrits/4')]:
    check(f'ancien lien {o}', m.req(o).loc == w)

print('Fichiers envoyés')
php = b'<?php echo "PIRATE".(6*7); ?>'
r = m.req('/api/chat', {'message': ''}, {'image': ('x.php', php)}); check('PHP déguisé en image refusé', r.code == 400, r.code)
r = m.req('/api/chat', {'message': ''}, {'image': ('x.php', PNG + php)}); last = m.req('/api/chat'); img = json.loads(last.text)['messages'][-1]
check('image piégée renommée en .png', r.code == 200 and img['image'].endswith('.png'), r.text)
r = m.req('/media/img/' + img['image']); check('et jamais exécutée', b'<?php' in r.raw and b'PIRATE42' not in r.raw and r.h['Content-Type'] == 'image/png')
m.req('/fichiers', {}, {'file': ('piège é.php', php)}); f = re.search(r'/media/file/(\d+)', m.req('/fichiers').text)
r = m.req('/media/file/' + f[1]); check('dépôt PHP rendu tel quel, en téléchargement', r.raw == php and 'attachment' in r.h['Content-Disposition'])
check('fichier invisible pour un autre membre, même admin', a.req('/media/file/' + f[1]).code == 404)
aid = re.search(r'data-me="(\d+)"', a.req('/').text)[1]; mid = re.search(r'data-me="(\d+)"', m.req('/').text)[1]
m.req('/fichiers', {'share': f[1], 'to': aid}); check('lisible une fois partagé', a.req('/media/file/' + f[1]).raw == php)
a.req('/fichiers', {'delete': f[1]}); check('suppression réservée au propriétaire', m.req('/media/file/' + f[1]).code == 200)
m.req('/fichiers', {'delete': f[1]}); check('suppression', m.req('/media/file/' + f[1]).code == 404)
webp = __import__('base64').b64decode('UklGRiIAAABXRUJQVlA4IBYAAAAwAQCdASoBAAEADsD+JaQAA3AAAAAA')
pics = lambda: re.findall(r'src="/media/img/([a-f0-9]{24}\.\w+)" alt="(Photo|Bann)', m.req('/profil').text)
m.req('/profil', {'username': 'test_membre', 'bio': ''}, {'profile_picture': ('image.webp', webp), 'banner': ('image.webp', webp)}); p1 = pics()
check('photo et bannière recadrées enregistrées', len(p1) == 2 and all(n.endswith('.webp') for n, _ in p1) and m.req('/media/img/' + p1[0][0]).code == 200, p1)
m.req('/profil', {'username': 'test_membre', 'bio': ''}, {'profile_picture': ('image.webp', webp)}); p2 = pics()
check('nouveau recadrage : ancienne photo supprimée, bannière gardée', p2[0] != p1[0] and p2[1] == p1[1] and m.req('/media/img/' + p1[0][0]).code == 404, p2)
check('bannière non-image refusée', 'pas une image' in (m.req('/profil', {'username': 'test_membre', 'bio': ''}, {'banner': ('a.png', php)}), m.req('/profil'))[1].text)

print('Vidéos')
r = m.req('/media/video/1', headers={'Range': 'bytes=0-99'}); check('lecture partielle', r.code == 206 and len(r.raw) == 100 and r.h['Content-Range'].startswith('bytes 0-99/'), r.code)
r = m.req('/media/video/1', headers={'Range': 'bytes=-10'}); check('fin de fichier', r.code == 206 and len(r.raw) == 10)
r = m.req('/media/video/1', headers={'Range': 'bytes=999999999999-'}); check('plage impossible : 416', r.code == 416)
check('toutes les vidéos ont leur fichier', 'fichier manquant' not in a.req('/admin/videos').text)

print('Chat')
evil = '<img src=x onerror=alert(1)> & "é"'
m.req('/api/chat', {'message': evil}); d = json.loads(a.req('/api/chat').text)['messages'][-1]; check('message reçu intact', d['text'] == evil)
check('suppression interdite au membre', m.req('/api/chat', {'delete': d['id']}).code == 403)
a.req('/api/chat', {'delete': d['id']}); a.req('/api/chat', {'delete': img['id']})
check('suppression par l\'admin', d['id'] not in json.loads(m.req('/api/chat').text)['recent'] and m.req('/media/img/' + img['image']).code == 404)

print('Notifications')
last = json.loads(a.req('/api/ping').text); check('rien à afficher à la première visite', last['messages'] == [])
m.req('/api/chat', {'message': evil}); d = json.loads(a.req(f'/api/ping?after={last["last"]}').text)
check('message affiché hors du chat', [(x['name'], x['text']) for x in d['messages']] == [('test_membre', evil)], d)
check('une seule fois', json.loads(a.req(f'/api/ping?after={d["last"]}').text)['messages'] == [])
check('pas de notification pour son propre message', json.loads(m.req(f'/api/ping?after={last["last"]}').text)['messages'] == [])
time.sleep(1.1); a.req('/api/chat'); check('plus rien une fois le chat ouvert', json.loads(a.req(f'/api/ping?after={last["last"]}').text)['messages'] == [])
check('fermé sans connexion', anon.req('/api/ping?after=0').code == 401)
a.req('/api/chat', {'delete': d['last']})

print('Devine l\'épisode')
jpg = __import__('base64').b64decode('/9j/4AAQSkZJRgABAQEAYABgAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/wAALCAABAAEBAREA/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/9oACAEBAAA/APn+v//Z')
ids = sorted(set(re.findall(r'/video/(\d+)', m.req('/videos').text)), key=int)
for i in ids:
    for k in range(2): r = a.req(f'/api/image-jeu/{i}', {}, {'frame': ('i.jpg', jpg)})
check('images envoyées par un admin', r.code in (200, 409), r.text)
check('images refusées à un membre', m.req(f'/api/image-jeu/{ids[0]}', {}, {'frame': ('i.jpg', jpg)}).code == 403)
check('fausse image refusée', a.req(f'/api/image-jeu/{ids[0]}', {}, {'frame': ('i.jpg', b'<?php 1;')}).code in (400, 409))
check('jeu fermé aux membres avant ouverture', m.req('/jeux/episode').code == 404 and m.req('/api/jeux/episode', {'do': 'start'}).code == 403 and 'href="/jeux"' not in m.req('/').text)
check('admin : essai avant ouverture', a.req('/jeux/episode').code == 200)
check('tri réservé aux admins', m.req('/admin/jeu').code == 403 and m.req('/admin/jeu', {'do': 'open'}).code == 403)
g0 = re.findall(r'value="(\d+/[a-f0-9]{16}\.jpg)"', a.req('/admin/jeu').text); x = g0[0]
check('image du tri cachée aux membres', a.req('/admin/jeu/' + x).code == 200 and m.req('/admin/jeu/' + x).code == 403)
a.req('/admin/jeu', {'do': 'drop', 'drop[]': [x, '../../config/config.php', '1/../../x.jpg']}); g1 = re.findall(r'value="(\d+/[a-f0-9]{16}\.jpg)"', a.req('/admin/jeu').text)
check('images cochées retirées, rien d\'autre', set(g0) - set(g1) == {x} and a.req('/').code == 200 and a.req('/admin/jeu/' + x).code == 404)
a.req('/admin/jeu', {'do': 'open'}); check('jeu ouvert aux membres', m.req('/jeux/episode').code == 200)
E = '/api/jeux/episode'; J = lambda r: json.loads(r.text)
g = J(m.req(E, {'do': 'start'})); P = f'{E}/{g["play"]}'
check('partie créée sans la réponse', g['total'] == 10 and len(g['round']['options']) == 4 and set(g) == {'play', 'total', 'round'} and set(g['round']) == {'n', 'options'}, g)
check('pas de réponse avant l\'image', m.req(P, {'n': 0, 'choice': g['round']['options'][0]['id']}).code == 409)
check('image suivante cachée', m.req(P + '?n=1').code == 404)
check('partie d\'un autre fermée', a.req(P + '?n=0').code == 404 and a.req(P, {'n': 0, 'choice': 1}).code == 404)
check('fermé sans connexion', anon.req(P + '?n=0').code == 401 and anon.req('/jeux/episode').code == 303)
rd, score, right = g['round'], 0, 0
while rd:
    im = m.req(f'{P}?n={rd["n"]}'); bad = im.code != 200 or im.h['Content-Type'] != 'image/jpeg'
    if bad: break
    d = J(m.req(P, {'n': rd['n'], 'choice': rd['options'][0]['id'], 'points': 9999, 'score': 9999})); ok = d['correct'] == rd['options'][0]['id']; right += ok; score += d['points']
    if ok != (90 <= d['points'] <= 100) or d['score'] != score: bad = True; break
    if rd['n'] == 0: check('une seule réponse par image', m.req(P, {'n': 0, 'choice': d['correct']}).code == 409)
    rd = d['round']
check('points comptés par le serveur', not bad, d)
check('fin de partie', d['round'] is None and d['best'] >= score and m.req(P, {'n': 10, 'choice': 1}).code == 409, d)
check('retrait d\'image réservé aux admins', m.req(P, {'do': 'drop', 'n': 0}).code == 403)
# une partie parfaite est impossible sans connaître les réponses : on rejoue jusqu'à marquer
while not score:
    g = J(m.req(E, {'do': 'start'})); P = f'{E}/{g["play"]}'; rd = g['round']
    while rd: m.req(f'{P}?n={rd["n"]}'); d = J(m.req(P, {'n': rd['n'], 'choice': rd['options'][0]['id']})); rd = d['round']
    score = d['score']
rank = m.req('/jeux/episode').text; check('score au classement', 'class="me"' in rank and f'<strong>{d["best"]}</strong>' in rank)
check('classement de toujours', f'<strong>{d["best"]}</strong>' in a.req('/jeux/episode?classement=toujours').text)
g = J(a.req(E, {'do': 'start'})); P = f'{E}/{g["play"]}'; a.req(P + '?n=0'); time.sleep(17.5)
late = None
for o in g['round']['options'][:1]: late = J(a.req(P, {'n': 0, 'choice': o['id']}))
check('réponse en retard : 0 point', late['points'] == 0 and late['late'] is True, late)
check('menu Jeux', a.req('/jeux').loc.endswith('/jeux/episode') and 'href="/jeux"' in a.req('/').text)
a.req('/admin/jeu', {'do': 'close'}); check('jeu refermé', m.req('/jeux/episode').code == 404)

print('Écrits')
bad = '<h2>Titre</h2><p onclick="x()">Été <b>gras</b></p><script>alert(1)</script><a href="javascript:alert(1)">lien</a><a href="https://example.org">ok</a><iframe src="//x"></iframe><svg onload=alert(1)></svg><img src=x onerror=alert(1)><p style="text-align:center;position:fixed">c</p>'
r = a.req('/ecrits/nouveau', {'title': 'Test <b>', 'content': bad}); u = r.loc; t = a.req(u).text; body = t[t.index('class="prose"'):t.index('id="commentaires"')]
check('HTML dangereux retiré', not re.search(r'<script|onclick|onerror|onload|javascript:|iframe|svg|position', body), body[:400])
check('mise en forme gardée', all(x in body for x in ['<h2>Titre</h2>', 'Été <b>gras</b>', 'https://example.org', 'text-align: center']), body[:400])
check('brouillon invisible aux autres', m.req(u).code == 404)
wid = u.split('/')[-1]; a.req('/ecrits/mes-textes', {'id': wid, 'do': 'publish'}); check('visible une fois publié', m.req(u).code == 200)
m.req(u, {'text': 'Commentaire <i>test</i>'}); check('commentaire échappé', 'Commentaire &lt;i&gt;test' in a.req(u).text)
check('membre sans badge : pas d\'écriture', m.req('/ecrits/nouveau', {'title': 'x', 'content': 'x'}).code == 403)
a.req('/ecrits/mes-textes', {'id': wid, 'do': 'delete'}); check('suppression du texte', a.req(u).code == 404)

print('Mandats')
form = {'destinateur': 'Joueur', 'emission': time.strftime('%Y-%m-%dT%H:%M'), 'emetteur': 'Moi', 'fonction_emetteur': 'Garde', 'motif': 'Test', 'notes': '', 'duree': '2'}
check('création réservée au Conseil', m.req('/minecraft/mandats', form).code == 403)
code = a.req('/minecraft/mandats', form).loc.split('=')[-1]; t = m.req('/minecraft/mandats?code=' + code.lower()).text; check('mandat vérifiable par un membre', 'valable jusqu' in t)
check('code inventé signalé', 'Aucun mandat' in m.req('/minecraft/mandats?code=WF-000000').text)
i = re.search(r'name="delete" value="(\d+)"', a.req('/minecraft/mandats').text); a.req('/minecraft/mandats', {'delete': i[1]})

print('Martin')
before = int(re.search(r'(\d+) dingueries?', m.req('/martin').text)[1]); m.req('/martin', {'phrase': 'test auto'}); t = a.req('/martin').text
check('compteur +1 et chrono remis à zéro', int(re.search(r'(\d+) dingueries?', t)[1]) == before + 1 and int(re.search(r'data-since="(\d+)"', t)[1]) < 10)
a.req('/martin', {'delete': re.search(r'name="delete" value="(\d+)"', t)[1]})

print('Quiz (une partie complète à deux, environ 45 s)')
q = a.req('/quiz', {'do': 'create', 'title': 'Partie test', 'n': '5'}).loc; ap = '/api' + q
code = re.search(r'class="clock">(\w{6})<', a.req(q).text)[1]
check('rejoindre avec le code', m.req('/quiz', {'do': 'join', 'code': code.lower()}).loc == q)
check('le joueur ne peut pas lancer', m.req(q, {'do': 'start'}).code == 403)
a.req(q, {'do': 'start'}); good = {'a': 0, 'm': 0}; seen = []; leaked = same = False
end = time.time() + 120
while time.time() < end:
    s = json.loads(a.req(ap).text)
    if s['status'] == 'finished': break
    if s['index'] not in seen and not s['correct']:
        seen.append(s['index']); s2 = json.loads(m.req(ap).text); same = s2['question'] == s['question']
        a.req(ap, {'answer': 'A', 'index': s['index']}); leaked |= json.loads(m.req(ap).text)['correct'] is not None
        r = json.loads(m.req(ap, {'answer': 'B', 'index': s['index']}).text)
        good['a'] += r['correct'] == 'A'; good['m'] += r['correct'] == 'B'
        check(f'question {s["index"] + 1} : bonne réponse montrée quand tous ont répondu', r['correct'] in 'ABCD')
        check('  seconde réponse refusée', m.req(ap, {'answer': 'C', 'index': s['index']}).code == 409)
    time.sleep(1)
check('mêmes questions pour les deux joueurs', same); check('réponse jamais révélée avant', not leaked); check('5 questions jouées', seen == [0, 1, 2, 3, 4], seen)
t = m.req(q).text; sc = dict(re.findall(r'grow">(test_\w+)</span><strong>(\d+)', t))
check('scores justes', sc == {'test_admin': str(good['a']), 'test_membre': str(good['m'])}, (sc, good))

print('Déconnexion')
m.req('/deconnexion', {}); check('session fermée', m.req('/chat').code == 303)
print(f'\n{len(fails)} échec(s)' + (' : ' + ', '.join(fails) if fails else '')); sys.exit(bool(fails))
