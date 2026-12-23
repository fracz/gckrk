# 10: Pełny zestaw podstawowych rankingów osób

**What to build:** Organizator może odświeżyć i pokazać zeszłoroczny zestaw rankingów znalezień, założeń i FTF-ów, wraz z regionalnymi i szczególnymi wariantami. Są to pełne definicje źródeł oraz działające slajdy, nie tylko odnośniki do stron statystyk.

**Blocked by:** 03.

**Status:** ready-for-agent

- [ ] Przeniesiono definicje poprzedniej edycji należące do rodzin TopFinders, TopHidden i TopFTF, bez dublowania już istniejącej definicji demonstracyjnej.
- [ ] Uwzględniono uczestnictwo i organizowanie eventów oraz występujące warianty obszaru, typów keszy, starych keszy i filtrów szczególnych, w tym własnych filtrów tam, gdzie występowały.
- [ ] Okres, miejsce zamieszkania uczestnika i położenie kesza zachowują odrębne znaczenie zgodne z definicją; nie są zamieniane jednym ogólnym filtrem regionu.
- [ ] Zapytania są sprawdzone względem metadanych i zamiaru slajdu; błędne lub powielone fragmenty starych adresów nie są kopiowane bez walidacji.
- [ ] Każda pozycja korzysta ze wspólnego odświeżania wszystkich lub wskazanych identyfikatorów, zapisuje wymagane dane i działa na slajdzie offline.
- [ ] Tytuł, Top N i opcjonalne odsłanianie etykiet można zmienić bez zmiany definicji źródła i bez kolejnego pobrania.
- [ ] Metadane opisują semantykę okresu oraz możliwość porównania, ale żadna definicja nie włącza porównania automatycznie.
- [ ] Brak danych lub niedostępny filtr jest raportowany jawnie i nie tworzy fałszywego pustego, poprawnego wyniku.
- [ ] Ręcznie sprawdzono pokrycie tej rodziny względem poprzedniej edycji, reprezentatywne warianty zapytań i ich wyświetlanie.

Akceptacja jest ręczna. Zestaw testów automatycznych nie jest wymagany. Pozostałe rodziny rankingów należą do ticketów 11 i 12; implementacja porównań nie jest warunkiem rozpoczęcia tego ticketu.
