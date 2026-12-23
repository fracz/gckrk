# 14: Kompletna edycja → bezpieczny pakiet offline i odtwarzalne archiwum

**What to build:** Organizator składa wszystkie obsługiwane materiały w jedną edycję, którą może pokazać bez internetu, opublikować statycznie i odtworzyć po latach z wersjonowanych wejść. Końcowy pakiet zawiera wyłącznie wybrane treści i wymagane zasoby, bez sekretów oraz surowych importów.

**Blocked by:** 08, 09, 10, 11, 12, 13.

**Status:** ready-for-agent

- [ ] Kompletna konfiguracja łączy zwykłe eventy, serię, różne układy zdjęć, rankingi osób i keszy, liczby ręczne, import lokalny, wybrane porównania i wspomnienia w jeden spójny pokaz.
- [ ] Sprawdzono pokrycie zeszłorocznego katalogu 36 wejść statystycznych oraz powiązanych liczb; każda pozycja ma odpowiednią definicję lub jawnie opisane ograniczenie źródła, bez cichego pominięcia i bez fabrykowania danych.
- [ ] Wynik zawiera wszystkie wymagane lokalne biblioteki, style, fonty, zdjęcia oraz ewentualne wyświetlane awatary. Sam pokaz nie zależy od CDN, bazy ani zdalnych obrazów i nie zawiera filmów.
- [ ] Ten sam katalog działa po bezpośrednim otwarciu wejściowego HTML bez sieci i przez hosting statyczny; PHP nie jest potrzebne do oglądania.
- [ ] Budowanie i podgląd nie odświeżają danych. Brak lub niespójność wymaganych wejść daje czytelny raport, bez zastępowania wcześniejszego użytecznego wyniku uszkodzoną prezentacją.
- [ ] Raport budowania wskazuje brakujące lub zachowane po nieudanym odświeżeniu dane. Slajdy zachowują właściwe źródła i daty, także gdy różne statystyki mają różną aktualność.
- [ ] Do publikacji trafiają tylko wybrane materiały i dane potrzebne do ich pokazania; pakiet nie zawiera konfiguracji z sekretami, sesji, tokenów formularzy, pełnych surowych zgłoszeń ani niewybranych galerii.
- [ ] Trwałe wejścia obejmują konfigurację, wybrane zoptymalizowane zdjęcia oraz snapshoty statystyk i wspomnień potrzebne do odtworzenia edycji. Nie wymagają zachowania cache ani działającej sesji.
- [ ] Ręcznie odtworzono edycję z zachowanych wejść przy niedostępnej bazie, źródłach zdalnych i surowym cache, bez modyfikowania archiwum 2025.
- [ ] Ręcznie przejrzano czytelność całego przykładowego pokazu na rozmiarze prezentacyjnym, w tym pionowe fotografie, długie wspomnienie, serię i różne wykresy.
- [ ] Organizator otrzymuje krótką instrukcję odświeżania wszystkich lub wybranych danych, pracy z agentem, budowania, podglądu, publikowania i odtwarzania edycji.
- [ ] Potwierdzono, że pokaz i WWW używają tej samej wersji redakcyjnej. Instrukcja przypomina o ręcznej kontroli praw i zgód przed udostępnieniem.

Akceptacja jest ręczna. Zestaw testów automatycznych, automatyczny deployment, commity i push nie są wymagane. Wystarczy reprezentatywna kompletna edycja demonstracyjna; opracowanie wszystkich kandydatów na eventy nie jest częścią tego ticketu.
