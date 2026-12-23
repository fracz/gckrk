# 02: Galeria wybranego eventu → lokalny przegląd zdjęć

**What to build:** Organizator wskazuje event, a komenda pobiera jego dostępną galerię Geocaching.com, w tym zdjęcia z logów, i udostępnia lokalny przegląd materiałów. Ponowienie pobierania wykorzystuje już pobrane zdjęcia. Ticket potwierdza rzeczywisty dostęp do galerii, zamiast zakładać, że listing lub pierwsza partia logów ją zastępuje.

**Blocked by:** 01.

**Status:** ready-for-agent

- [ ] CLI pobiera materiały tylko wskazanego eventu. Nie pobiera przy okazji zdjęć pozostałych wydarzeń.
- [ ] Sposób uwierzytelnienia jest zgodny z dostępnym mechanizmem GeoPulse, bez uruchamiania jego poleceń, zmieniania bazy ani dodawania nowego procesu automatycznego logowania.
- [ ] Zweryfikowano rzeczywiste źródło galerii, obecność zdjęć dołączonych do logów i sposób przechodzenia przez dostępne strony.
- [ ] Pobieranie obejmuje wszystkie dostępne strony; częściowego wyniku nie opisuje jako kompletnej galerii. Ograniczenia źródła są jawnie raportowane.
- [ ] Zdjęcia mają stabilne identyfikatory oraz zachowane źródło i autorstwo, jeśli są dostępne, bez tokenów sesyjnych w zapisywanych metadanych.
- [ ] Lokalny przegląd pozwala obejrzeć pobrane zdjęcia i jednoznacznie odwołać się do ich identyfikatorów.
- [ ] Ponowne uruchomienie nie pobiera ponownie poprawnie zachowanych materiałów, nie mnoży identycznych wpisów i pozwala bezpiecznie dokończyć przerwane pobranie.
- [ ] Błąd sesji, niedostępne zdjęcie lub zmiana formatu odpowiedzi daje czytelny raport, zachowuje poprawnie pobrane materiały i nie ujawnia sekretów.
- [ ] Surowa galeria pozostaje cache poza wersjonowanymi materiałami i publikowanym wynikiem. Nie zmienia wyboru zdjęć ani treści zapisanego eventu.
- [ ] Ręcznie zademonstrowano pobranie rzeczywistej galerii z potwierdzeniem stronicowania, jej lokalny przegląd i bezpieczne ponowienie operacji.

Akceptacja jest ręczna. Zestaw testów automatycznych nie jest wymagany. Docelowa selekcja z agentem, optymalizacja wybranych zdjęć i układy prezentacji należą do ticketu 07.
