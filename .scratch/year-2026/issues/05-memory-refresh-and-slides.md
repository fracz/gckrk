# 05: Wspomnienia z bazy → aktualne teksty i zdjęcia na slajdach

**What to build:** Organizator jawnie odświeża wszystkie wspomnienia albo wskazanych autorów, a następnie buduje slajdy z najnowszej zapisanej treści i zdjęć. Wypowiedzi zachowują oryginalne brzmienie i nie wymagają połączenia z bazą podczas generowania lub pokazu.

**Blocked by:** 01.

**Status:** ready-for-agent

- [ ] CLI odczytuje rzeczywiste zgłoszenia i oba dostępne zdjęcia z konfigurowalnego rocznego źródła, początkowo z tabeli podsumowania za 2026.
- [ ] Odczyt pozostaje bez zapisu do bazy; snapshoty i wynik zawierają wyłącznie pola potrzebne prezentacji, bez tokenów formularzy i pustych zaproszeń.
- [ ] Pełne odświeżenie odkrywa nowe zgłoszenia, a odświeżenie wskazanych nicków aktualizuje tylko tych autorów i zachowuje dane pozostałych. Nieznany cel daje czytelny komunikat.
- [ ] Poprawny import zastępuje wcześniejszy tekst i zdjęcia najnowszą wersją źródłową, również gdy autor usunął zdjęcie lub wyczyścił zgłoszenie.
- [ ] Zgłoszenie bez tekstu i zdjęć jest pomijane. Zgłoszenie zawierające tylko zdjęcia można pokazać bez wymyślania treści.
- [ ] Tekst jest bezpiecznie wyświetlany bez streszczania i parafrazowania; dłuższą wypowiedź można podzielić na czytelne części bez pomijania jej fragmentów.
- [ ] Nick i zdjęcia pozostają powiązane z właściwą wypowiedzią, a zdjęcia użyte na slajdach są dostępne lokalnie.
- [ ] Budowanie i podgląd czytają zapisany import, nie pytają bazy o nowsze dane i nie odtwarzają tekstu przez AI.
- [ ] Błąd odczytu lub niepoprawny import nie niszczy poprzednich użytecznych danych i nie ujawnia sekretów.
- [ ] Ręcznie zademonstrowano rzeczywisty import, slajdy tekstowe i zdjęciowe, aktualizację jednej osoby oraz zachowanie nieodświeżanych zgłoszeń. Zmiany do prób wykonuje się na lokalnych danych lub kontrolowanym źródle, nie przez zmienianie produkcyjnych zgłoszeń.

Akceptacja jest ręczna. Zestaw testów automatycznych nie jest wymagany. Rozkład autorów między bloki i trwała kolejność nicków należą do ticketu 13; tutaj wystarcza pokazanie wspomnień w jednym bloku.
