# 03: Pierwszy ranking Project-GC → wykres offline

**What to build:** Organizator odświeża pierwszy rzeczywisty ranking osób z Project-GC i ogląda go jako wykres w prezentacji offline. Komenda zapisuje dane z opisem źródła, a wygląd slajdu można zmieniać niezależnie od zapytania.

**Blocked by:** 01.

**Status:** ready-for-agent

- [ ] Zweryfikowano poprawną odpowiedź z rzeczywistymi danymi rankingu, a nie tylko dostępność strony statystyk lub brak komunikatu o logowaniu.
- [ ] Pobieranie korzysta z dostępnej zapisanej sesji, bez zapisywania do bazy GeoPulse, zmiany jego flag uwierzytelnienia i automatycznego odnawiania sesji.
- [ ] Definicja statystyki oddziela rodzaj źródła, filtry i okres od tytułu, jednostki i liczby wyświetlanych pozycji.
- [ ] Pierwsza definicja dotyczy rankingu osób, np. znalezień. Snapshot zachowuje stabilne tożsamości źródłowe, wyniki, metadane zakresu i daty pobrania lub wygenerowania.
- [ ] CLI potrafi odświeżyć wszystkie obecnie zdefiniowane pozycje albo wskazane identyfikatory. Nieprawidłowy identyfikator nie uruchamia odświeżenia wszystkiego.
- [ ] Obsłużono pobranie zakresu potrzebnego do wybranego Top N i informację o częściowości danych. Suma widocznych pozycji nie jest przedstawiana jako wynik całej społeczności.
- [ ] Wykres działa z lokalnymi zasobami i zapisanym snapshotem. Zmiana tytułu lub Top N oraz kolejne budowanie nie wywołują Project-GC.
- [ ] Slajd udostępnia źródło i właściwą datę danych. Publiczny wynik nie zawiera sesji ani innych materiałów uwierzytelniających.
- [ ] Nieudana lub niepoprawna odpowiedź zachowuje ostatni poprawny snapshot. Brak wcześniejszych danych jest raportowany jako niedostępność, a nie wynik zero.
- [ ] Ręcznie zademonstrowano rzeczywiste odświeżenie, wykres offline i błąd źródła bez utraty wcześniejszego wyniku.

Akceptacja jest ręczna. Zestaw testów automatycznych nie jest wymagany. Pozostałe rodziny rankingów i porównania roczne są oddzielnymi ticketami.
