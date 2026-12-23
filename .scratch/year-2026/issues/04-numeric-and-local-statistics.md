# 04: Liczniki Project-GC i dane ręczne → slajdy liczbowe

**What to build:** Organizator może pokazywać liczbowe podsumowania pobierane z Project-GC, własne liczby oraz lokalnie importowane statystyki społeczności. Każda pozycja zachowuje właściwy sposób aktualizacji, znaczenie i źródło zamiast udawać ranking pobierany jednym mechanizmem.

**Blocked by:** 03.

**Status:** done

- [ ] Rzeczywiście pobrano przynajmniej jedno podsumowanie liczbowe Project-GC, np. liczbę eventów dla określonego obszaru i okresu.
- [ ] Definicja podsumowania zachowuje filtry miejsca, dat i typów keszy; wyświetlana liczba odpowiada właśnie tym filtrom.
- [ ] Konfiguracja pozwala zdefiniować liczbę ręczną z etykietą, jednostką lub objaśnieniem i dostępną informacją o źródle oraz aktualności.
- [ ] Można zaimportować lokalne dane społeczności w postaci zgodnej z dotychczasowym materiałem, np. przygotowane wyniki Ploteczek, i pokazać je jako liczby lub istniejący wykres.
- [ ] Odświeżanie wszystkich lub wskazanych statystyk rozróżnia źródła zdalne, lokalne i wartości ręczne. Brak lokalnego wejścia nie nadpisuje wcześniejszych danych pustym wynikiem.
- [ ] Slajdy liczbowe powstają z zapisanych wejść i działają offline. Samo budowanie nie otwiera źródeł zdalnych ani bazy.
- [ ] Błąd jednej odświeżanej pozycji zachowuje jej poprzedni wynik, nie cofa poprawnych aktualizacji pozostałych i pojawia się w podsumowaniu operacji.
- [ ] Lokalny import nie publikuje surowej rozmowy ani innych niepotrzebnych danych; do prezentacji trafiają wyłącznie wymagane wyniki.
- [ ] Ręcznie pokazano licznik Project-GC, liczbę ręczną, lokalny import i niezależną aktualizację wskazanej pozycji.

Akceptacja jest ręczna. Zestaw testów automatycznych nie jest wymagany. Automatyczna integracja z WhatsApp i roczne porównania nie należą do tego ticketu.

## Weryfikacja implementacji

- 2026-12-23: rzeczywiste odświeżenie `eventy-region` zwróciło 254 kesze typu Event Cache w Małopolsce według dat ukrycia w 2026 r.; snapshot zachowuje filtry i datę danych.
- W tymczasowej edycji sprawdzono ręczną wartość 145 i lokalny import przygotowanych wyników `2025/stats/ploteczki.json` (8733 wiadomości). Selektywny import zadziałał bez konfiguracji bazy; wygenerowano prezentację offline z obu liczb.
- Sprawdzono zachowanie poprzedniego snapshotu po usunięciu lokalnego wejścia oraz po błędzie konfiguracji bazy; błąd zdalny nie zablokował importu lokalnego ani wartości ręcznej.
- Organizator zdecydował o oznaczeniu zadania jako gotowego; przegląd slajdów w przeglądarce nie został odnotowany w tej weryfikacji.
