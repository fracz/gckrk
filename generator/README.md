# Generator prezentacji

Niezależna aplikacja CLI wymaga PHP 8.1+ z rozszerzeniami PDO MySQL, fileinfo, mbstring, GD, EXIF, cURL i DOM. Zawiera lokalną wersję Reveal.js 6.0.2 (licencja w `vendor/reveal-6.0.2/LICENSE`). Nie uruchamia GeoPulse.

## Katalog i wybór wydarzeń

```sh
php generator/cli.php refresh-event-catalogue 2026
```

Wynik w `generator/cache/catalogues/2026/events.json` służy wyłącznie do wyboru: `events` zawiera wpisy z datą rozpoczęcia w wybranym roku, a `undated_year_unknown` wpisy z Małopolski bez daty rozpoczęcia, których roku nie można ustalić. Źródłem jest lokalna baza GeoPulse (`region = Małopolskie`, typy 6, 13, 453, 3653 i 1304); jej zawartość nie gwarantuje pełnego pokrycia platformy. Dostępne są kod, nazwa, właściciel, daty, typ, lokalizacja i odnośnik. Odświeżenie nie pobiera galerii ani nie zmienia konfiguracji eventów i prezentacji. Błąd zachowuje poprzedni katalog. Opcjonalny argument po roku wskazuje plik konfiguracji bazy.

## Jedno wydarzenie

Polecenia poniżej uruchamiaj z katalogu repozytorium:

1. Pobierz pierwszą wersję eventu:

   ```sh
   php generator/cli.php collect 2026 GCXXXX
   ```

   Domyślnie używany jest `config.php` z katalogu `geopulse` sąsiadującego z repozytorium. Można wskazać inny plik jako ostatni argument: `php generator/cli.php collect 2026 GCXXXX /ścieżka/do/config.php`. Plik PHP musi zwracać tablicę z kluczami `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, tak jak konfiguracja GeoPulse. Traktuj go jako zaufany kod i przechowuj poza repozytorium; użyj konta z uprawnieniami tylko do odczytu. Odczyt odbywa się w transakcji tylko do odczytu. Ponowne wywołanie nie nadpisze istniejącego JSON ani nie odświeży go z bazy.

2. W `generator/editions/2026/events/GCXXXX.json` edytuj `title`, `date` (YYYY-MM-DD), `organizers`, `description` i tablicę `points`. Zdjęcie jest opcjonalne: pozostaw `photo` puste albo skopiuj własne zdjęcie do `generator/editions/2026/media/` i wpisz w `photo` np. `media/moje.jpg`. Data pochodzi z daty rozpoczęcia eventu; jeśli jej brak, wpisz sprawdzoną datę ręcznie przed budowaniem. Dostępna data końcowa jest zapisana w `source_end_date` informacyjnie, niezależnie od daty wyświetlanej. `collect` przyjmuje również kod spoza katalogu lub regionu, o ile event znajduje się w dostępnej bazie. Zdjęcia JPEG, PNG, WebP i GIF są kopiowane bez zmian, więc przed udostępnieniem sprawdź ich prawa oraz metadane.
3. Dodaj kod do tablicy `events` w `generator/editions/2026/edition.json` oraz do wybranego miesiąca w `layout.json`. Zapisany plik eventu sam w sobie nie dodaje slajdu.
4. Zbuduj i otwórz prezentację:

   ```sh
   php generator/cli.php build 2026
   php generator/cli.php preview 2026
   ```

   Podgląd jest dostępny pod `http://127.0.0.1:8080/`; opcjonalny trzeci argument zmienia port. Po edycji JSON ponownie uruchom `build` i odśwież przeglądarkę. Podgląd nie pobiera danych.

`collect` zapisuje też `attended_count`, `mniam_count` oraz `source_start_date` i `source_end_date`. Aby odświeżyć te pola dla wszystkich eventów z listy edycji, bez zmieniania ich opracowania, użyj:

```sh
php generator/cli.php refresh-event-details 2026
```

Opcjonalny argument po roku wskazuje plik konfiguracji bazy. Dane pochodzą z GeoPulse, z transakcji tylko do odczytu. `attended_count` to liczba dostępnych logów Attended w tabeli `geopulse_log`, nie liczba uczestników ani gwarancja kompletności źródła; brak pola oznacza brak danych, nie zero. `mniam_count` to liczba logów z tej samej tabeli, dowolnego typu, których treść zawiera dokładny znacznik `{MNIAM}` (z uwzględnieniem wielkości liter); wielokrotne wystąpienie w jednym logu liczy się raz. `source_start_date` i `source_end_date` przechowują daty i godziny źródłowe w UTC; na slajdzie godziny są przeliczane na `Europe/Warsaw`. Dane zapisane w JSON nie odświeżają się podczas budowania.

Gotowy wynik to samodzielny plik `2026.html` w katalogu głównym repozytorium: zawiera lokalne zasoby i wybrane zdjęcia, więc można go otworzyć lub opublikować bez dodatkowych plików. Jest on zastępowany przy każdym poprawnym budowaniu edycji 2026. Alternatywny wynik to `generator/output/2026/current/`: otwórz `index.html` bezpośrednio lub opublikuj **zawartość** tego katalogu jako statyczną stronę. Budowanie nie łączy się z bazą ani siecią. Każdy poprawny build tworzy nową wersję i atomowo przełącza `current`; błędne dane nie zastępują poprzedniej wersji. Stare wersje i nieudane próby pozostają w ignorowanym katalogu `output/` i można je usuwać ręcznie.

Konfiguracja edycji, pliki eventów i wybrane zdjęcia są trwałymi danymi do wersjonowania. `output/`, `cache/` i `config.local.php` są ignorowane przez Git; nie umieszczaj haseł w JSON ani zdjęciach. Surowe zdjęcia, inne niewybrane materiały i konfiguracja bazy nie są kopiowane do wyniku.

## Wspomnienia

```sh
php generator/cli.php refresh-memories 2026
php generator/cli.php refresh-memories 2026 'Nick jednej osoby' [--config=/ścieżka/config.php]
php generator/cli.php build 2026
```

Pierwsze polecenie odczytuje wszystkie zgłoszenia, drugie tylko zastępuje zapisane dane wskazanych nicków (można podać kilka, wielkość liter ma znaczenie). Wyczyszczone zgłoszenie usuwa wspomnienie; nieznany nick przerywa operację. Baza jest odczytywana w transakcji tylko do odczytu, bez tokenów formularzy. Tabelę można zmienić w `edition.json` przez `memories_table`; domyślnie jest to `podsumowanie` i wybrany rok. Źródło musi mieć kolumny `username`, `description`, `photo1`, `photo2`, a zdjęcia muszą być danymi JPEG, PNG, GIF lub WebP.

Snapshot `snapshots/memories.json` i zdjęcia w `media/memories/` są trwałymi danymi do wersjonowania. Poprzedni snapshot pozostaje przy błędzie; stare zdjęcia mogą zostać w katalogu, ale build publikuje tylko aktualnie wskazane. Sprawdź zgodę i metadane przed publikacją. Build i podgląd używają wyłącznie zapisanego importu; tekst jest wyświetlany bez parafrazy. Kolejność nicków można zmieniać w tablicy `memory_order` w `edition.json`. Odświeżenie dopisuje nowych uczestniczących autorów na jej końcu, sortując nowe nicki; puste zgłoszenia nie są dopisywane, a nicki bez aktualnego wspomnienia są pomijane. Przy starszym snapshocie nicki brakujące w konfiguracji są wyświetlane na końcu w stabilnej kolejności.

## Układ prezentacji

`editions/2026/layout.json` zawiera uporządkowaną listę `blocks`. `intro`, `credits` i `end` to wstęp, informacja o autorstwie i zakończenie. Blok `month` określa numer miesiąca i kolejność kodów `events`; blok `statistics` ma `title`, nazwę istniejącego tła z `2025/images/bgs/` i listę identyfikatorów `items` z `statistics.json`; `memories` oznacza miejsce na wspomnienia. Każdy skonfigurowany event i statystyka muszą wystąpić dokładnie raz. Seria pojawia się przy evencie wskazanym przez jej `before`; serie bez `before` wymagają bloku `series-tail`. Tła są kopiowane do wyniku i działają offline; archiwum 2025 nie jest zmieniane.

Każdy miesiąc, grupa statystyk i niepusty blok wspomnień tworzy osobną kolumnę Reveal.js: w bok przechodzi się do kolejnego bloku, w dół — przez jego slajdy. Grupę statystyk i niepusty blok wspomnień poprzedza slajd tytułowy. Slajdy wspomnień są dzielone między dowolną liczbę miejsc według liczby autorów, z zachowaniem ich kolejności i wszystkich slajdów jednej osoby w jednym bloku. Przy mniejszej liczbie autorów zajęte miejsca rozkładają się w całej prezentacji. Puste miejsca nie tworzą slajdów. Jeżeli są wspomnienia, potrzebne jest przynajmniej jedno miejsce.

Liczby pod nazwami miesięcy odświeża osobne polecenie `php generator/cli.php refresh-monthly-statistics 2026` (opcjonalny argument to ścieżka do konfiguracji bazy). Wynik jest zapisywany w `snapshots/monthly-statistics.json`; build nie łączy się z bazą. Eventy w Małopolsce i Krakowie obejmują typy eventowe GeoPulse, również CITO, według daty rozpoczęcia w czasie warszawskim; uwzględniane są tylko eventy, które już się rozpoczęły w chwili odświeżenia. Kraków oznacza dokładnie `county = Kraków`, bez powiatu Krakowskiego. Opublikowane i zarchiwizowane kesze dotyczą Małopolski, bez typów eventowych: liczba unikalnych kodów GC według dat dostępnych logów `published` i `archive`, do dnia odświeżenia, niezależnie od źródła logu. Ponowne publikacje lub archiwizacje w różnych miesiącach mogą policzyć ten sam kesz w więcej niż jednym miesiącu. Dane GeoPulse nie muszą zawierać wszystkich logów; brak snapshotu jest pokazywany jako niedostępność, a nie zera.

Podczas odświeżania zdjęcia wspomnień są zapisywane jako JPEG, z dłuższym bokiem nie większym niż 2000 px, bez powiększania mniejszych. Orientacja EXIF jest uwzględniana, przezroczystość zastępuje białe tło, a animowany GIF zostaje zamieniony na pojedynczy obraz. Dane EXIF nie są kopiowane. Wcześniej zapisane zdjęcia zmienią format i rozmiar po ponownym odświeżeniu wspomnień.

Każdy autor ma slajd z avatarem i pełnym tekstem, a jeśli dodał zdjęcia — kolejny slajd z tym samym nagłówkiem i wszystkimi zdjęciami. Wspomnienie zawierające tylko zdjęcia ma jeden slajd. Tekst jest początkowo rozmyty; kolejne kliknięcie go odsłania. Rozmiar tekstu dopasowuje się do dostępnego miejsca, więc bardzo długie wypowiedzi mogą wymagać szczególnej uwagi przy przeglądzie. Po imporcie uruchom `php generator/cli.php refresh-memory-avatars 2026`, aby pobrać avatary autorów wspomnień bez odświeżania rankingów. Jeśli adresu brak w GeoPulse, używany jest dostępny wpis z archiwalnego `user_avatars.php`; archiwalny adres może być nieaktualny. Do czasu pobrania używany jest dostępny lokalnie avatar z rankingu lub neutralny symbol.

Statystyka `local-memories` liczy zapisane wpisy snapshotu przy każdym budowaniu, a `previous_value` w definicji przechowuje liczbę z poprzedniej prezentacji. Brak snapshotu oznacza brak danych, nie zero. W obecnym imporcie 2026 część treści odnosi się do 2025 i wymaga sprawdzenia.

Statystyki WhatsAppa są wpisywane ręcznie w `statistics.json`: `value` to bieżący rok, `previous_value` poprzedni. Wartości dla 2026 są przykładowe i należy je zastąpić, wraz z oznaczeniem źródła, przed publikacją.

## Ranking Project-GC

```sh
php generator/cli.php refresh-statistics 2026
php generator/cli.php refresh-statistics 2026 top-finders
php generator/cli.php build 2026
```

Pierwsze polecenie odświeża wszystkie definicje, drugie tylko wskazane identyfikatory (można podać kilka). Opcja `--config=/ścieżka/config.php` wybiera konfigurację bazy. Polecenie czyta zapisaną sesję Project-GC w transakcji tylko do odczytu; nie odnawia jej i nie zmienia GeoPulse. W razie wygaśnięcia sesji odnów ją dostępnym tam sposobem. Błędy zachowują poprzedni snapshot; poszczególne statystyki są zapisywane niezależnie.

W `editions/2026/statistics.json` część `source` definiuje ranking mieszkańców kraju i regionu oraz okres; `display` określa tytuł, jednostkę, Top (1–300), liczbę pozycji na slajdzie `per_slide` (1–30, domyślnie 20) i opcjonalne `reveal_labels: true`, które odsłania kolejno nick i wynik. Większy ranking jest dzielony na kolejne slajdy. Zmiana wyglądu i ponowny `build` nie łączą się z Project-GC. Odświeżanie pobiera do 300 pozycji niezależnie od Top. Starszy snapshot z mniejszym zakresem może wymagać odświeżenia; do tego czasu build ostrzega i pokazuje dostępny fragment. Snapshoty w `editions/2026/snapshots/` są trwałymi danymi do wersjonowania. Zawierają datę wygenerowania, datę pobrania, filtry, liczbę pozycji w źródle i informację o częściowości. Wykres nie sumuje wyników jako wyniku społeczności. Brak snapshotu jest widoczny jako niedostępność.

`project-gc-profile-ranking` obsługuje rodziny osób wymienione w `rankingPeriods()` w `statistics.php`. `country` i opcjonalny `region` oznaczają miejsce zamieszkania profilu, a `filter_crc_country`, `filter_crc_region` i `filter_crc_county` w `source.filters` — położenie kesza. Okres `from`–`to` dotyczy daty logu, ukrycia lub **publikacji kesza** (`period_semantics`: `log`, `hidden`, `published`); `current` oznacza bieżący stan bez filtra daty. FTF-y z poprzedniej edycji filtrowano po dacie publikacji, nie dacie FTF. Typy i rozmiary używają aktualnych nazw Project-GC; filtr starszych keszy zachowuje historyczną granicę `2005-01-01`. Odpowiedź jest sprawdzana względem wszystkich żądanych filtrów. `comparable` opisuje przydatność danych do porównania, ale nie uruchamia go; z nowych rodzin porównanie obsługuje obecnie tylko `TopNumCountries`.

Rankingi podróży i Jasmera liczą obszary lub miesiące ukrycia keszy znalezionych w danym okresie. FP Logged sumuje punkty keszy znalezionych w tym okresie; FP H-index dotyczy keszy ukrytych w tym okresie, ale punkty mogą zmieniać się po jego zakończeniu. MD jest całościowym stanem bieżącym. D+T/dzień i najlepszy miesiąc zachowują datę podaną przez źródło. Procent Krakowa dotyczy bieżącej puli keszy w powiecie Kraków i profili z całej Polski, zgodnie z metadanymi poprzedniego snapshotu. Historyczne linki kilku rankingów zawierały nazwę profilu docelowego, ale nie ograniczała ona wyników do tej osoby; w nowych zapytaniach pominięto ją. Ukryty w prezentacji 2025 ranking FP H-index również odtworzono na podstawie jego snapshotu. Wyniki FP i procent mogą zmieniać się po czasie, więc nie oznaczono ich jako historycznie porównywalnych.

`project-gc-geocache-ranking` obsługuje `TopLoggedGeocaches` i `TopFavWilson`, według położenia kesza (`country`, `region`). `log_from`/`log_to` filtrują datę logu, a niezależne `hidden_from`/`hidden_to` — datę ukrycia. Ranking popularności zachowuje liczbę ze źródła, a ranking Wilsona wynik Wilsona oraz oddzielnie aktualną liczbę FP. Wilson jest dolną granicą przedziału ufności dla udziału FP, a nie samą liczbą ani zwykłym procentem FP ([Project-GC](https://project-gc.com/w/Wilson_score)). Rok ukrycia wybiera kohortę, nie stan historyczny wyniku Wilsona ani FP. Snapshot przechowuje identyfikator Project-GC, kod GC, nazwę, dostępnego właściciela i wynik; slajdy `style: bar` lub `style: list` tworzone są lokalnie, z odnośnikami do kesza i właściciela. Opcja `display.reverse` odwraca kolejność wyświetlania wybranego Top, zachowując numery miejsc; `display.reverse_reveal` odwraca kolejność odsłaniania pozycji na każdym slajdzie listy. Pobieranych jest do 300 pozycji niezależnie od wyświetlanego Top. Porównanie tych rankingów nie jest jeszcze obsługiwane, nawet gdy `comparable` oznacza jego potencjalną przydatność.

`znalezienia-krowy` wskazuje filtr własny „Krowy” nr 4 zalogowanego konta. Jeśli filtr jest niedostępny, odświeżanie zgłosi błąd. Pusty ranking również jest zgłaszany jako niedostępny i nie zastępuje wcześniejszego snapshotu.

### Rankingi logów GeoPulse

`refresh-statistics` obsługuje również `geopulse-log-ranking`, np. `logi-dnf`, `logi-serwis` i `logi-potrzebny-serwis`. Zapytanie w transakcji tylko do odczytu liczy poszczególne logi według autora z `geopulse_log` dla daty `log_date` i położenia kesza (`country`, `region` w `geopulse_cache`), niezależnie od miejsca zamieszkania autora. Obejmuje wszystkie zapisane źródła importu; pomija użytkowników z flagą `blacklist`. Dane GeoPulse nie muszą zawierać wszystkich logów opublikowanych w serwisie, dlatego wyniki opisano jako dostępne logi, a nie pełny ranking Małopolski. `dnf` oznacza Didn't find it, `om` — Owner Maintenance, a `oar` łączy Needs Maintenance z Owner Attention Requested: baza nie pozwala tych dwóch typów rozdzielić. Liczba logów nie musi być liczbą różnych keszy ani wykonanych napraw.

Snapshoty są zapisywane lokalnie, bez kontaktu z Project-GC; identyfikatory osób pochodzą z GeoPulse, nie z Project-GC. Do 300 pozycji można wyświetlić bez ponownego odświeżania. Pusty wynik lub błąd zachowuje poprzedni snapshot. Porównania między latami dla tego źródła nie są obecnie obsługiwane.

`mapa-logow-swiat` odświeża się przez `php generator/cli.php refresh-statistics 2026 mapa-logow-swiat`. Mapa obejmuje logi `found` i `attended` GeoPulse z danego okresu i wszystkich autorów, bez filtrowania po miejscu zamieszkania ani blacklisty; pomija źródła `external_import` i `krakow`. Kraj pochodzi z lokalizacji kesza. Logi bez kraju są zliczane osobno. Po najechaniu pokazuje nicki do pięciu autorów, a dla większej liczby tylko wynik; małe obszary mają dodatkowe przyciski. Wynik może być niepełny, a dla nieznanego kraju build zgłasza brak konturu zamiast go pomijać. `generator/world-map.json` to lokalnie przetworzona mapa Natural Earth 1:50m Admin 0 Countries (domena publiczna), osadzana w wyniku offline.

### Porównanie z poprzednim rokiem

Dodaj `"comparison": true` na poziomie wybranej definicji, obok `source` i `display`, po czym odśwież tę statystykę. Domyślnie porównanie jest wyłączone. Automatycznie obsługiwane są roczne rankingi TopFinders i TopNumCountries oraz liczniki GeocachesPerArea z pełnym okresem roku edycji; wartości ręczne i lokalne korzystają z ręcznej wartości poprzedniego roku. Inne okresy i źródła są jawnie odrzucane. Zmiana opcji wymaga odświeżenia: bez pełnej pary build pokaże niedostępność.

Odświeżenie pobiera oba lata z tymi samymi filtrami, nie korzysta z archiwum 2025 i atomowo zapisuje obie strony w jednym snapshocie edycji. Błąd pozostawia poprzednią parę i nie blokuje innych statystyk. Raport podaje daty zachowanej pary; obie daty wygenerowania są zapisane w snapshocie, a slajd pokazuje datę bieżącego roku. Ranking dopasowuje profile po identyfikatorze Project-GC; poprzedni rok pobiera do 300 pozycji, a brak dopasowania oznacza brak danych, nie zero. W nawiasie jest wynik poprzedniego roku, a nie poprzednia pozycja; dla czytelności slajd porównania ma maksymalnie 15 wierszy. Licznik pokazuje poprzednią wartość bez zmiany liczbowej. Build nie pobiera danych.

W rankingu `display.comparison_style` może mieć wartość `inline` (domyślną, wynik poprzedniego roku w nawiasie), `movement` albo `movement-only`. Wariant `movement` pokazuje pierwszy zwykły slajd, a następnie slajdy porównania dla wszystkich stron rankingu; `movement-only` od razu pokazuje porównanie. Porównanie zawiera bieżący wynik, zmianę wartości oraz ↑ lub ↓ i liczbę zmienionych pozycji (↔ oznacza tę samą pozycję). Remisy mają tę samą pozycję źródłową. Brak osoby w pobranym zakresie poprzedniego rankingu oznacza brak obu porównań, nie zero. W edycji 2026 warianty te są włączone odpowiednio dla `top-finders` i `odwiedzone-kraje`.

### Liczby i import lokalny

`project-gc-area-count` (przykład `eventy-region`) liczy wszystkie obszary odpowiedzi GeocachesPerArea dla kraju, regionu, typów i przedziału **dat ukrycia**. Uwzględnia archiwalne kesze i minione eventy; pobiera wszystkie strony, nie sumuje Top N. Data na slajdzie jest datą wygenerowania danych Project-GC. Po zmianie filtrów wymagane jest ponowne odświeżenie.

Opcjonalne `source.county` wybiera dokładnie jeden obszar z pełnej odpowiedzi regionalnej. `eventy-krakow` oznacza „Małopolskie / Kraków”, bez sąsiedniego obszaru „Krakowski”; odnośnik źródłowy otwiera regionalne zestawienie Project-GC, z którego wybierany jest ten wiersz. Jeśli źródło nie zawiera wskazanego obszaru, odświeżanie zgłasza brak danych i zachowuje poprzedni snapshot. Na slajdzie liczbowym pierwsze kliknięcie odsłania bieżącą wartość, a następne wartość poprzedniego roku.

Przykładowe dodatkowe wpisy w `statistics.json`:

```json
"liczba-reczna": {
  "source": {"kind": "manual", "value": 145, "reference": "Podsumowanie 2025, liczba eventów w Krakowie", "as_of": "2025-12-27"},
  "display": {"title": "Eventy w Krakowie w 2025", "unit": "eventów"}
},
"ploteczki": {
  "source": {"kind": "local-ploteczki", "path": "2025/stats/ploteczki.json", "reference": "Przygotowane wyniki Ploteczek 2025", "as_of": "2025"},
  "display": {"title": "Ploteczki 2025", "unit": "wiadomości w przygotowanym zestawieniu"}
}
```

Wartość ręczną edytuje się w konfiguracji; odświeżanie jej nie zmienia. Import przyjmuje przygotowany JSON w dotychczasowym formacie `data` z `profile.username` i `cnt`; sumuje wszystkie podane liczniki wiadomości, bez przetwarzania surowej rozmowy. Ścieżka jest względna względem katalogu repozytorium. Snapshot zawiera tylko sumę i metadane, bez nazw użytkowników czy rozmowy. Sprawdź datę i znaczenie źródła przed publikacją. Brak lub błąd pliku zachowuje poprzedni snapshot. Odświeżanie pozycji lokalnych i ręcznych nie wymaga bazy; błąd sesji lub bazy dla jednej pozycji zdalnej nie blokuje pozostałych.

### Avatary rankingu

```sh
php generator/cli.php refresh-avatars 2026
php generator/cli.php build 2026
```

Pierwsze polecenie odczytuje adresy avatarów osób z wyświetlanego Top oraz autorów zapisanych wspomnień w `geopulse_user` (dopasowanie po dokładnym nicku), pobiera dostępne obrazy i zapisuje je w `editions/2026/media/avatars/` według identyfikatora profilu ze snapshotu lub skrótu nicku autora. Opcjonalny argument po roku wskazuje plik konfiguracji bazy. Dane bazy są wyłącznie odczytywane, a błędne lub brakujące zdjęcie nie usuwa poprzedniej lokalnej kopii. Pliki avatarów należy wersjonować razem z edycją. Build korzysta tylko z lokalnych kopii i umieszcza obrazy w HTML; dla brakujących pokazuje neutralny symbol.

Brakujące adresy można uzupełnić osobno w GeoPulse dla istniejących użytkowników, uruchamiając w katalogu GeoPulse `php cli geopulse:fetch-user-profile-details 'NICK'`, a następnie ponowić `refresh-avatars`. To polecenie aktualizuje bazę GeoPulse i może oznaczyć autoryzację Geocaching.com jako nieważną, jeśli sesja wygasła; generator nie uruchamia go automatycznie. Sprawdź prawa do wykorzystania i publikacji avatarów.

## Galeria wybranego eventu

```sh
php generator/cli.php gallery 2026 GCB2GBZ
```

Aby pobrać tylko pierwsze zdjęcia, można użyć `php generator/cli.php gallery 2026 GCB2GBZ --limit=20`. Po osiągnięciu limitu cache jest oznaczony jako niepełny; wcześniejsze zdjęcia w nim pozostają.

Opcjonalny ostatni argument wskazuje plik konfiguracji bazy GeoPulse, tak jak w `collect`. Event musi istnieć w bazie. Polecenie odczytuje dostępną sesję Geocaching.com z `geopulse_config` w transakcji tylko do odczytu, bez logowania i bez modyfikowania GeoPulse. W razie wygaśnięcia sesji należy odnowić ją dostępnym tam sposobem.

Otwórz `generator/cache/galleries/2026/GCB2GBZ/index.html` w przeglądarce. `manifest.json` zawiera identyfikatory zdjęć, adresy źródłowe, dostępne odnośniki do logów i sumy kontrolne; widok galerii nie udostępnia autorów. Komenda przechodzi przez strony galerii, która zawiera zdjęcia logów, i podaje liczbę zdjęć oraz stron. Dostęp jest ograniczony uprawnieniami użytej sesji; usunięte lub niedostępne materiały mogą nie pojawić się w źródle. W razie błędu raport oznacza wynik jako niepełny, a poprawnie pobrane zdjęcia pozostają w cache. Ponowienie sprawdza istniejące pliki i pobiera brakujące lub uszkodzone. Starsze pobrane materiały pozostają w cache także po zniknięciu ze źródła; po pełnym pobraniu są oznaczane w przeglądzie i w polu `source_current` manifestu.

Cache nie jest wersjonowany ani publikowany, a polecenie nie zmienia konfiguracji eventu i nie wybiera zdjęć do prezentacji. Pobierana jest dostępna większa wersja bez sufiksu miniatury; przy pierwszym ponowieniu starszy cache z pomniejszonymi obrazami zostanie odświeżony. Nie zmienia to już przygotowanych kopii w edycji: ich wymiana wymaga ponownego przygotowania i jawnej edycji JSON. Przed wykorzystaniem zdjęć sprawdź prawa, zgodę na publikację i metadane; wybrane materiały należy zapisać osobno jako trwałe zasoby.

## Serie eventów

`editions/2026/series.json` zawiera jawne listy kodów `members`, tytuły, wyświetlane daty, organizatorów, opisy i punkty. Każdy kod musi występować w zachowanym `snapshots/series-events.json`; powtórzenie kodu w tej samej lub innej serii jest błędem. Członkowie serii nie są dodatkowo wyświetlani jako osobne eventy, nawet jeśli pozostają na liście `events`. Jawne ustawienie `"show_members": true` przywraca te osobne slajdy. `before` wskazuje kod eventu z tej listy, przed którym pojawia się seria; `null` umieszcza ją na końcu eventów. Serie wskazujące ten sam kod zachowują kolejność w pliku JSON. Zmiana składu lub pozycji wymaga jawnej edycji konfiguracji.

W edycji 2026 serie wielomiesięczne rozłożono w miesiącach z mniejszą liczbą innych eventów. Po zmianie składu serii lub kolejności eventów sprawdź i w razie potrzeby popraw `before` oraz kolejność serii o tej samej pozycji: generator nie wylicza tych pozycji ponownie z dat.

Po okładce, a przed zdjęciami i cytatami, wyświetlane są pełna lista eventów i statystyki. Lista zawiera kod GC, nazwę i datę z zapisanego snapshotu (data przeliczona na czas warszawski). Przy mniej niż 10 eventach ma jedną kolumnę, a przy większej liczbie dwie. W długich seriach tekst jest odpowiednio mniejszy, aby zmieściła się na jednej planszy. Opis widnieje tylko na okładce.

```sh
php generator/cli.php refresh-series-statistics 2026
php generator/cli.php refresh-series-statistics 2026 quickmeet
```

Polecenie odczytuje GeoPulse wyłącznie w transakcji tylko do odczytu i zapisuje osobny `snapshots/series-statistics.json`, bez zmiany opisów, składu ani zdjęć. Liczba eventów obejmuje wszystkie wskazane wydarzenia, także przyszłe. Liczba logów obejmuje dostępne wpisy `Attended` z datą nie późniejszą niż dzień odświeżenia dla eventów z terminem do tego dnia; nie jest gwarancją pełnej frekwencji. Ranking pokazuje pięć pierwszych nicków wraz ze wszystkimi remisującymi na piątej pozycji, według liczby różnych eventów z takim dostępnym logiem; logi bez znanego nicku nie trafiają do rankingu. Źródło może być niepełne. Po zmianie składu serii należy odświeżyć jej statystyki przed kolejnym buildem. Błąd pobierania zachowuje poprzedni snapshot.

```sh
php generator/cli.php gallery-series 2026 quickmeet
php generator/cli.php prepare-event-photo 2026 GCBGTM8 gallery ID_Z_MANIFESTU
php generator/cli.php build 2026
```

`gallery-series` zbiera galerie wszystkich wskazanych członków, ponownie wykorzystuje lokalne pliki i zgłasza błędy poszczególnych eventów. Nie zmienia składu ani wyboru zdjęć. W `series.json` pola `cover`, `photo_sequence` i `quotes` działają jak dla pojedynczego eventu; mogą łączyć materiały różnych członków i własne zdjęcia. Cytaty pochodzą z oryginalnych logów, a pole `event` w cytacie wskazuje kod źródłowego wydarzenia. Identyfikatory, źródła i dostępne autorstwo pozostają w obiektach zdjęć. Bez okładki seria jest pokazywana tekstowo; sekwencja i cytaty wymagają okładki. Wybór zdjęć, cytaty i opis są trwałe i nie zmieniają się przy pobieraniu galerii.

Podawaj liczby wraz z ich znaczeniem i zakresem źródła w opisie lub punktach; liczba niepełnych logów nie jest pełną frekwencją. Konfiguracja 2026 zawiera robocowe opisy i wybór zdjęć do redakcyjnej weryfikacji. Galeria źródłowa może nie podawać autorów; przed publikacją sprawdź prawa i zgody.

### Selekcja zdjęć z agentem

1. Otwórz przegląd galerii lub poproś agenta o obejrzenie zdjęć w `cache/galleries/ROK/KOD/`; identyfikatory znajdują się w przeglądzie i `manifest.json`. Własne pliki można obejrzeć bezpośrednio. Agent proponuje różnorodną historię: ludzi, aktywność, miejsce i detal, uwzględnia jakość i unika identycznych lub podobnych kadrów. Nie identyfikuje osób. Organizator decyduje o wyborze, prawach i zgodach.
2. Dla każdego wybranego zdjęcia przygotuj trwałą kopię i skopiuj wypisany obiekt do JSON eventu:

   ```sh
   php generator/cli.php prepare-event-photo 2026 GCB2GBZ gallery ID_Z_MANIFESTU
   php generator/cli.php prepare-event-photo 2026 GCB2GBZ local /ścieżka/własne.jpg
   ```

   Kopia w `editions/2026/media/events/` to JPEG o boku do 2000 px, z uwzględnioną orientacją EXIF; metadane EXIF są usuwane, przezroczystość zamieniana na białe tło, GIF spłaszczany. Identyfikator, adres źródła, log, opis i autor są wypisywane, o ile źródło je udostępnia. Własne `author` i `source` można dopisać do obiektu. Nie umieszczaj w nich danych uwierzytelniających. Zapisz zdjęcia razem z JSON w Git.
3. Ustaw `cover` jako obiekt zdjęcia, a `photo_sequence` jako uporządkowaną tablicę grup po 1–3 obiekty. Okładka jest pełnoekranowym tłem; kolejne kliknięcia odsłaniają grupy zdjęć, pozostawiając nagłówek eventu na miejscu. Przykład:

   ```json
   "cover": {"path": "media/events/GCXXXX/okladka.jpg", "fit": "cover", "position": "50% 40%"},
   "photo_sequence": [
     [{"path": "media/events/GCXXXX/widok.jpg"}],
     [{"path": "media/events/GCXXXX/pion.jpg", "fit": "contain"},
      {"path": "media/events/GCXXXX/detal.jpg", "fit": "cover", "position": "70% 50%"}]
   ]
   ```

   `fit` to `contain` (domyślnie dla sekwencji, całe zdjęcie) lub `cover` (domyślnie dla okładki, wypełnienie z kadrowaniem). `position` to dwie wartości procentowe 0–100, domyślnie `50% 50%`. Pole eventu `"header_position": "top"` (domyślne) lub `"bottom"` umieszcza nagłówek okładki odpowiednio u góry albo u dołu. Przy zdjęciach i cytatach nagłówek jest zawsze u góry. `author`, jeśli podany, jest wyświetlany na zdjęciu. Kolejność i usunięcie obiektów oznaczają odpowiednio zmianę kolejności i wykluczenie. Gdy `cover` jest ustawione, starsze pole `photo` nie jest używane.
4. Uruchom `build` i `preview`, a następnie obejrzyj okładkę i kolejne slajdy, także zdjęcia pionowe. Zmiany w JSON wymagają ponownego budowania. Pierwszy zapis jest trwały: odświeżenie galerii nie modyfikuje JSON ani przygotowanych kopii, a build nie korzysta z cache. Niewybrane i wcześniej usunięte z konfiguracji zdjęcia nie trafiają do wyniku.

Opcjonalna tablica `quotes` w JSON eventu wyświetla po zdjęciach grupy do trzech cytatów z nieruchomym nagłówkiem, np. `{"author": "Nick", "text": "Oryginalny fragment logu", "log": "https://coord.info/GL123"}`. Przy selekcji korzystaj z `geopulse_log`, łącząc `user_id` z `geopulse_user.id` dla nazwy autora. Tekst i autor są zapisywane lokalnie, a odnośnik prowadzi do oryginalnego logu. Polecenie `refresh-event-avatars` pobiera również avatary autorów cytatów.

Avatar organizatora wskazanego eventu można pobrać osobno poleceniem `php generator/cli.php refresh-event-avatars 2026 GCB2GBZ`. Używa ono tej samej bazy i archiwalnych adresów co avatary wspomnień; istniejąca kopia zostaje zachowana, gdy pobranie się nie powiedzie. Build korzysta wyłącznie z lokalnej kopii; przy jej braku pokazuje neutralny symbol. Kod GC i nick organizatora są odnośnikami do Geocaching.com.
