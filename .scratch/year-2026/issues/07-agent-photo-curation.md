# 07: Selekcja z agentem → dopracowana sekwencja zdjęć eventu

**What to build:** Agent i organizator mogą przejrzeć pobrane oraz własne zdjęcia, zapisać reprezentatywny wybór w konfiguracji i od razu obejrzeć event jako okładkę z sekwencją zdjęć. Wybrane materiały stają się trwałymi wejściami prezentacji, niezależnymi od cache.

**Blocked by:** 02.

**Status:** done

- [ ] Dostępne są praktyczne przeglądówki lub kontaktówki z identyfikatorami, które można jednoznacznie wykorzystać w konfiguracji.
- [ ] Instrukcja pracy agenta opisuje przejście od przeglądu materiałów przez propozycję do zapisania wyboru i sprawdzenia podglądu; nie wymaga aplikacyjnego modułu wywołującego API AI.
- [ ] Kryteria selekcji obejmują historię eventu: ludzi, aktywność, miejsce i detal, jakość techniczną oraz ograniczenie identycznych i bardzo podobnych kadrów. Nie obejmują identyfikowania osób.
- [ ] Do wyboru można dodać własne zdjęcia lokalne, a organizator może ręcznie ustalić okładkę, kolejność i wykluczenia.
- [ ] Wybrane zdjęcia są przygotowane do wyświetlania, mają poprawną orientację i zachowują dostępne informacje o źródle oraz autorze.
- [ ] Trwałe kopie wybranych materiałów pozwalają zbudować event także wtedy, gdy surowy cache galerii jest niedostępny.
- [ ] Domyślny układ to zdjęcie przewodnie z czytelnym tytułem oraz kolejne zdjęcia lub małe zestawy odsłaniane kliknięciem.
- [ ] JSON pozwala dostosować układ i kadrowanie do zdjęć pionowych i poziomych; podgląd pokazuje te ustawienia.
- [ ] Pierwszy zapis wyboru jest trwały bez osobnej flagi zatwierdzenia. Odświeżenie galerii i kolejne budowanie go nie zmieniają; jawna edycja nadal działa.
- [ ] Ręcznie zademonstrowano kompletny event z wybranymi zdjęciami, własnym materiałem i mieszanymi proporcjami, a następnie ponowne pobranie galerii bez utraty opracowania.

Akceptacja jest ręczna. Zestaw testów automatycznych nie jest wymagany. Selekcja odbywa się przez agenta w repozytorium, nie przez nową autonomiczną integrację AI.

## Comments

- 2026-12-23: Organizator zaakceptował zamknięcie issue. Wydarzenie GCC0EFD zaplanowane na 30 grudnia pozostaje do ewentualnego uzupełnienia po jego odbyciu; przy pustych galeriach zapisane cytaty nie są wyświetlane bez okładki.
