# Kezdő prompt a következő chathez

Másold be az alábbi szöveget az új chat első üzenetének (a `---` vonalak közötti részt).

---

Szia! A Flexium Docs WordPress-bővítményen dolgozunk tovább (repó: `VargaFerencINF/kezikonyv`, munkaág és alapértelmezett ág: `claude/gallant-albattani-adwuew`). Magyarul válaszolj, a kód, a kommentek és a dokumentáció angolul készüljenek.

Kezdésként olvasd el ezeket, ebben a sorrendben, és csak utána kezdj bármibe:
1. `CLAUDE.md`: kötelező szabályok és konvenciók.
2. `docs/PROJECT-MEMORY.md`: a projekt teljes memóriája (állapot, az élő oldal felépítése és bővítményei, döntések, előzmények, buktatók, tesztkörnyezet, nyitott teendők).
3. `docs/ROADMAP.md` és `docs/CHANGELOG.md` legfrissebb bejegyzései.

Röviden, ahol tartunk:
- A bővítmény **élesben fut** a flexium.hu-n (`/dokumentacio/{tudásbázis}/{kategória}/{cikk}/`). A BetterDocs ki van kapcsolva. A legutóbbi verzió az **1.8.7**.
- Az élő szerver érzékeny (kb. 1 kérés/másodpercnél már 503-at ad), ezért **ne kérj le és ne crawlolj semmit a flexium.hu-ról**. Helyi másolaton tesztelj.
- A felhős munkamenetből nem lehet GitHub-kiadást létrehozni vagy törölni (403). A kiadást én indítom: Actions → Release → Run workflow a fenti ágon. A régi kiadásokat Actions → Cleanup releases törli. **Minden új verzió jelentésének végén küldd el a kiadás linkjét**: https://github.com/VargaFerencINF/kezikonyv/actions/workflows/release.yml
- Most az oldal többi részéről vezetjük ki az Elementort. Az `extras/flexium-elementor-audit/` bővítmény megmutatja, mi függ még tőle. A kapcsolat oldalt Elementor nélküli HTML-blokkra és egy új Contact Form 7 űrlapra (`1ccd976`) cseréltük.

Nyitott teendők (részletesen a PROJECT-MEMORY.md 10. pontjában):
1. Ha még nem történt meg: 1.8.7 kiadása, frissítés az élő oldalon, Dokumentáció → Ellenőrzés → „Linkek és képcímek javítása N dokumentumban”, majd W3 Total Cache → Purge All Caches.
2. Régi kiadások törlése (1.8.4 előttiek): Cleanup releases, keep = 4.
3. Az Elementor kivezetése oldalanként, az Elementor-függőség jelentés alapján.
4. Kapcsolati űrlap: automatikus válasz (Mail 2) szövege, címzett, próbaküldés magyar és angol oldalról.

A mai feladat: [IDE ÍRD A KONKRÉT KÉRÉST]

---

Ha új chat indul, a munkamenet jegyzetterülete (scratchpad) üres. A tesztkörnyezet újraépítésének módja a `docs/PROJECT-MEMORY.md` 9. pontjában van.
