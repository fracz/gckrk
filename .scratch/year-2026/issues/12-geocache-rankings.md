# 12: Rankingi keszy → popularność i Wilson

**What to build:** Organizator może odświeżać i pokazywać rankingi konkretnych keszy: popularności oraz Wilsona. Slajdy zawierają właściwe identyfikatory, nazwy, właścicieli i wyniki, zamiast traktować kesze jak uczestników rankingu osób.

**Blocked by:** 03.

**Status:** ready-for-agent

- [ ] Pokryto zeszłoroczne definicje TopLoggedGeocaches, w tym wariant dla keszy założonych w wybranym roku, oraz TopFavWilson.
- [ ] Wynik zachowuje stabilną tożsamość kesza i poprawnie mapuje kod GC, nazwę, dostępnego właściciela oraz wartości właściwe dla danej statystyki.
- [ ] Zakres dat znalezień i zakres dat założenia keszy pozostają odrębnymi filtrami; wybór kohorty nie jest przedstawiany jako historyczny stan oceny.
- [ ] Zweryfikowano znaczenie rankingu Wilsona oraz prezentowanych dodatkowych liczb, np. FP; nie zastąpiono ich dowolnym wspólnym polem.
- [ ] Obsługiwane są potrzebne wykresy i lista keszy z działającymi odnośnikami, bez konieczności połączenia z siecią do samego wyświetlania.
- [ ] Definicje działają przez istniejące odświeżanie wszystkich lub wybranych pozycji i korzystają ze wspólnej obsługi błędów oraz metadanych.
- [ ] Tożsamość i opis okresu nadają się do wspólnego mechanizmu porównań tam, gdzie takie porównanie jest sensowne, bez automatycznego włączania go dla całej grupy.
- [ ] Ręcznie sprawdzono oba rodzaje rankingów, wariant roczny, długie nazwy keszy oraz dane zapisane do pokazu offline.

Akceptacja jest ręczna. Zestaw testów automatycznych nie jest wymagany. Nowy mechanizm porównań nie jest częścią ticketu; ta grupa ma dostarczyć właściwe dane i prezentację keszy.
