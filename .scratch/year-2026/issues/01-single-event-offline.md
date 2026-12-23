# 01: Jeden event z bazy → prezentacja offline

**What to build:** Organizator może pobrać dane jednego wskazanego eventu, zapisać jego pierwszą wersję redakcyjną w JSON i wygenerować prezentację Reveal.js z tytułem, opisem i własnym zdjęciem. To pierwszy kompletny wycinek nowego, niezależnego generatora PHP, pozostawiający dotychczasowe edycje bez zmian.

**Blocked by:** None (can start immediately).

**Status:** ready-for-agent

- [ ] Publiczna operacja CLI odczytuje wskazany kod GC z dostępnego źródła i zapisuje lokalne dane wystarczające do późniejszego budowania bez dostępu do bazy.
- [ ] Połączenie wykorzystuje sposób konfiguracji znany z GeoPulse, ale generator ma własne zależności i nie uruchamia aplikacji ani poleceń GeoPulse. Odczyt nie zmienia danych ani stanu uwierzytelnienia w bazie.
- [ ] Konfiguracja edycji wskazuje rok, a konfiguracja eventu pozwala edytować tytuł, datę, organizatorów, dodatkowe punkty i lokalne zdjęcie.
- [ ] Pierwsza zapisana wersja eventu jest trwała od razu, bez osobnego zatwierdzania. Ponowienie pobrania nie nadpisuje jej; jawna ręczna edycja pozostaje możliwa.
- [ ] Budowanie korzysta wyłącznie z zapisanych danych i konfiguracji, bez połączenia z bazą, siecią lub AI.
- [ ] Wynik korzysta z lokalnych, przypiętych wersji zasobów Reveal.js i działa po otwarciu wejściowego HTML bez internetu oraz przez hosting statyczny.
- [ ] Organizator może uruchomić lokalny podgląd i zobaczyć skutki edycji JSON po ponownym zbudowaniu, bez niejawnego odświeżania źródeł.
- [ ] Niepoprawna konfiguracja, brak zdjęcia lub nieznany kod dają czytelny błąd i nie niszczą poprzedniego użytecznego wyniku.
- [ ] Rozdzielono trwałą konfigurację i wybrane zasoby od cache, sekretów i wyniku generowania. Konfiguracja oraz wynik nie zawierają haseł ani innych danych uwierzytelniających.
- [ ] Istniejąca prezentacja i dane za 2025 pozostają niezmienione. Ręcznie zademonstrowano odczyt rzeczywistego eventu, edycję i pokaz offline.

Akceptacja jest ręczna. Zestaw testów automatycznych nie jest wymagany. Ten ticket nie obejmuje katalogu regionalnego, pobierania galerii ani integracji statystyk i wspomnień.
