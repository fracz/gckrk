# 11: Rankingi podróży, jakości i osiągnięć osób

**What to build:** Organizator odzyskuje pozostałe zeszłoroczne rankingi osób dotyczące podróży, jakości i szczególnych osiągnięć. Wyniki są pobierane, zapisywane i poprawnie prezentowane z właściwą jednostką oraz znaczeniem okresu.

**Blocked by:** 03.

**Status:** ready-for-agent

- [ ] Pokryto poprzednie definicje z rodzin TopNumCountries, TopRegionFinders i TopCountyFinders, wraz z istniejącymi wariantami geograficznymi.
- [ ] Pokryto poprzednie definicje z rodzin TopHiddenMonthLoggers, TopFPLogged, TopFPHIndex, TopMDCachingPoints, TopLogImageUploaders, TopPointsDay, TopGeocachesMonth i TopFoundPercent.
- [ ] Dla każdej rodziny zweryfikowano rzeczywiste pola odpowiedzi, tożsamość uczestnika, interpretację wartości i jednostkę; nie założono automatycznie identycznej struktury i znaczenia wyniku.
- [ ] Filtry dat, obszaru i profilu odpowiadają zamiarowi statystyki, a różnice między starym linkiem i metadanymi są wyjaśnione zamiast bezmyślnie powielone.
- [ ] Statystyki bieżącego stanu, całościowe i okresowe są rozróżniane. Możliwość historycznego porównania wynika z możliwości źródła; nie jest domyślnie włączona.
- [ ] Wszystkie definicje działają przez wspólne odświeżanie wszystkich lub wskazanych pozycji, a slajdy powstają z lokalnych snapshotów.
- [ ] Wyświetlane liczby, procenty i jednostki zachowują właściwe znaczenie; sam wybór Top N nie zmienia zakresu źródła.
- [ ] Niedostępne źródło zachowuje poprzednie użyteczne dane i jest widoczne w raporcie zamiast być zastępowane zerem.
- [ ] Ręcznie sprawdzono kompletność tej grupy względem poprzedniej edycji oraz reprezentatywny ranking podróży, jakości, procentowy i bieżącego stanu.

Akceptacja jest ręczna. Zestaw testów automatycznych nie jest wymagany. Podstawowe rankingi osób i rankingi konkretnych keszy są objęte innymi ticketami.
