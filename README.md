# Wykresix
Aplikacja „WYKRESIX” jest nowym, samodzielnym produktem, który nie jest częścią większego systemu. Została zaprojektowana z myślą przede wszystkim o ludziach z dolegliwościami kardiologicznymi, których lwią część stanowią seniorzy, pod których dostosowane jest działanie aplikacji.
Dzięki "WYKRESIX" użytkownik może w prosty sposób monitorować swoje wyniki badań kardiologicznych, a także w razie potrzeby udostępniać je lekarzowi. Aplikacja umożliwia również generowanie wykresów z wynikami badań, które mogą być przydatne podczas wizyt lekarskich.

## Obsługa kont

Zaimplementowany zakres: rejestracja, logowanie i wylogowanie, walidacja formularzy,
izolacja kont oraz odzyskiwanie hasła przez e-mail. Interfejs pozostaje w Symfony/Twig.
Nie dodaje ekranów pomiarów, wykresów, udostępniania ani innych modułów produktu.

Nowe hasło przy rejestracji i resetowaniu wymaga minimum 6 znaków oraz co najmniej
jednej cyfry. Nie wymaga wielkich liter ani znaków specjalnych.

Po instalacji zależności i wykonaniu migracji aplikacja jest dostępna pod
http://localhost:8080. Gość jest przekierowywany do logowania. Po zalogowaniu
wyświetlane są dane bieżącego konta i przycisk wylogowania.

| Wymagania dokumentacji | Realizacja w tym zakresie |
| --- | --- |
| SRS KON-1, KON-2, INT-2; WBS `in!E23`, `in!E26` | Imię, e-mail, hasło, potwierdzenie hasła, wymagana akceptacja regulaminu i błędy przy polach. Nazwisko nie jest wymagane. |
| SRS KON-3; WBS `in!E27` | Normalizacja e-maila oraz unikalny indeks w bazie, także na wypadek równoczesnej rejestracji. |
| SRS KON-4, KON-5, INT-1; WBS `in!E24`, `in!E28` | Logowanie e-mailem i hasłem; polski komunikat błędu; ograniczenie liczby prób. |
| SRS KON-6, ZAB-6; WBS `in!E41` | Wylogowanie przez POST, kontrola CSRF i unieważnienie sesji. |
| SRS KON-7, INT-2; WBS `in!E29:E30` | Publiczny regulamin i polityka prywatności, linki w formularzu rejestracji. |
| WBS `in!E25` i wymaganie użytkownika | Reset hasła przez e-mail: losowy token, w bazie tylko SHA-256, ważność godzina, atomowe jednorazowe wykorzystanie, limity prób. |
| SRS DAT-11, DAT-12, PROG-8, ZAB-1–3, ZAB-5, ZAB-10 | Haszowanie haseł Symfony; domyślnie zamknięty filtr ORM właściciela; kontrola właściciela przy zapisie, aktualizacji i usuwaniu. |
| SRS ZAB-7 | Zakończenie sesji po 30 minutach braku aktywności, sprawdzane po stronie serwera. |
| SRS ZAB-4, KOM-1–2 | W środowisku `prod` wymagane HTTPS; wdrożenie wymaga certyfikatu TLS na serwerze lub reverse proxy. |
| SRS UZY-1–4, UZY-6, UZY-8, LOK-1–2 | Polski interfejs, tekst co najmniej 16 px, przyciski co najmniej 44 px, etykiety, fokus klawiatury, responsywność od 320 px. |
| SRS WDR-6 | Migracja zachowuje istniejące rekordy. Starsze konta bez e-maila wymagają uzupełnienia prawdziwego adresu przez administratora; migracja nie wymyśla adresów. |

Filtr `account_data` ogranicza istniejące encje pomiarów, przypomnień i udostępnień
do właściciela. Nie wprowadza mechanizmu udostępniania danych innym kontom.
Filtr działa dla zapytań ORM; kod korzystający z surowego SQL/DBAL musi jawnie
sprawdzać właściciela. Nowe operacje na danych użytkownika należy realizować przez
ORM i przetestować na dwóch kontach. Ochrona zapisu obejmuje również próbę zmiany
właściciela istniejącego rekordu.

### Poczta i reset hasła

Gdy `MAILER_DSN` jest pusty, niezdefiniowany lub ustawiony na `null://null`,
w lokalnym środowisku `dev` aplikacja wypisuje link resetowania hasła w konsoli
przeglądarki: **F12 → Console**. Po wysłaniu formularza dla istniejącego konta
link pojawi się w komunikacie `Wykresix — link do resetowania hasła`.
Nie wymaga to żadnej dodatkowej usługi. Gdy link nie powstanie (np. nie ma konta
lub konto nie jest aktywne), konsola pokaże informację o braku wygenerowanego linku.
Ten lokalny wariant umożliwia powtarzanie prób bez limitów wysyłki; każda próba
generuje nowy link i unieważnia poprzedni. Limity pozostają aktywne dla poczty
i poza środowiskiem `dev`.
W innych środowiskach link nie jest udostępniany przeglądarce; przed wdrożeniem
należy skonfigurować bramkę pocztową.

Po ustawieniu `MAILER_DSN` na adres bramki pocztowej aplikacja wysyła wiadomość
e-mail i nie wypisuje linku do konsoli. Błąd skonfigurowanego SMTP jest logowany,
a niedostarczony token zostaje unieważniony. Link prowadzi do formularza zmiany
hasła; po otwarciu token znika z adresu strony. Udany reset unieważnia stary token
oraz wcześniejsze zalogowane sesje.

W `.env.local` lub zmiennych środowiska ustaw przed wdrożeniem:

- `APP_SECRET`: własny losowy sekret.
- `APP_BASE_URL`: właściwy adres aplikacji z HTTPS, używany w wiadomościach,
  niezależnie od nagłówka Host żądania.
- `MAILER_DSN`: dane serwera SMTP; domyślnie pusty, aby wypisywać link do konsoli.
- `MAILER_FROM`: prawdziwy adres nadawcy dla serwera pocztowego.
- `APP_OPERATOR_NAME` i `APP_CONTACT_EMAIL`: prawdziwe dane operatora i kontaktu.
- `APP_TERMS_URL` i `APP_PRIVACY_URL`: domyślnie `/regulamin`
  i `/polityka-prywatnosci`; można wskazać zatwierdzone dokumenty zewnętrzne.

Regulamin i polityka prywatności to przygotowane na potrzeby projektu wersje
robocze dotyczące obsługi kont. Przed publicznym wdrożeniem trzeba uzupełnić dane
administratora, dostawców, okres przechowywania logów i informacje o ewentualnych
transferach danych. Nie obejmują jeszcze przetwarzania danych o zdrowiu w modułach,
których ta zmiana nie implementuje.

### Testy obsługi kont

Testy wymagają osobnej bazy z końcówką `_test`. Przy domyślnej konfiguracji Dockera
przygotuj ją raz:

```bash
docker compose exec db mysql -uroot -proot_password -e "CREATE DATABASE IF NOT EXISTS app_db_test; GRANT ALL PRIVILEGES ON app_db_test.* TO 'app_user'@'%';"
docker compose exec -e APP_ENV=test php php bin/console doctrine:migrations:migrate --no-interaction
```

Uruchamianie testów i walidacji:

```bash
docker compose exec php vendor/bin/phpunit
docker compose exec php php bin/console lint:container
docker compose exec php php bin/console lint:twig templates
docker compose exec php php bin/console doctrine:schema:validate
```

Testy czyszczą dane wyłącznie w bazie testowej i sprawdzają jej nazwę przed
czyszczeniem. Obejmują m.in. odmowę odczytu i zapisu cudzych danych, zmianę
właściciela, CSRF, wygaśnięcie sesji, limity prób oraz ważność i jednorazowość resetu.

Wygląd formularzy odtworzono z dostarczonego eksportu `Untitled.zip`, przede
wszystkim ekranu `Logowanie.svg` (390 × 780). Obejmuje tło `#F6F8FC`, akcent
`#3563D9`, tekst `#19283F`, obramowania `#DCE3EE`, zaokrąglenia 14 px i układ
formularza. Logo i ikona podglądu hasła pochodzą z wektorów eksportu; font Inter
jest przechowywany lokalnie z licencją w `public/fonts`. Rejestracja i odzyskiwanie
hasła korzystają z tego samego stylu. Etykiety zachowują minimum 16 px wymagane
w SRS, mimo mniejszego tekstu w makiecie.

CAPTCHA widoczne w makiecie pozostaje poza zleconym zakresem; aplikacja nie
prezentuje pozornej weryfikacji antybotowej. Ekran logowania zawiera działający
odnośnik do odzyskiwania hasła i dokumentów. Pozostałe ekrany pomiarów z eksportu
nie są implementowane w tej zmianie. Implementacja nie deklaruje pełnej zgodności
całego produktu z SRS: obejmuje wyłącznie powyższy zakres kont.

---
# Pierwsze uruchomienie aplikacji
Ten przewodnik opisuje jednorazową konfigurację projektu na nowym komputerze.
Kroki wykonywane w tej sekcji są wymaganie tylko przy pierwszym uruchomieniu projektu. 
Pracę z aplikacją po pomyślnej instalacji opisuje sekcja "Codzienna praca z projektem" poniżej.

## 1. Wymagania wstępne

Upewnij się, że masz zainstalowane:
- Git
- Docker (na Linuksie Desktop lub Engine (osobiście polecam engine), na Windowsie lub Macu Desktop)
  - Instrukcja instalacji Dockera: https://docs.docker.com/get-docker/

## 2. Pobranie repozytorium

Sklonuj repozytorium i przejdź do głównego katalogu projektu:

a) Jeżeli korzystasz z PhpStorm, możesz użyć opcji "Project from Version Control" i wkleić adres repozytorium. W tym celu:
- Wybierz File (trzy kreski w lewym górnym rogu) -> Project from Version Control
- Wklej adres repozytorium (https://github.com/mvciejka/wykresix) i kliknij "Clone"

b) Jeżeli korzystasz z terminala, użyj poniższych komend:
```bash
cd /sciezka/do/katalogu/gdzie/chcesz/umiescic/projekt
git clone -b dev https://github.com/mvciejka/wykresix.git
# upewnij się, że jesteś na branchu dev:
git branch
cd wykresix
```

## 3. Uruchomienie aplikacji
> **Ważne:** Przed uruchomieniem upewnij się, że porty **8080** (aplikacja WWW) oraz **3306** (MySQL) nie są zajęte przez inne lokalne usługi.

### 1. Zbudowanie i uruchomienie kontenerów Dockera
Przejdź do katalogu głównego projektu i uruchom poniższą komendę:
```bash
docker compose up -d --build
```
Polecenie zbuduje obraz PHP z wymaganymi rozszerzeniami na podstawie Dockerfile, pobierze obrazy Nginx oraz MySQL 8.4 i uruchomi wszystkie usługi w tle.

### 2. Instalacja zależności PHP
```bash
docker exec wykresix-php composer install
```

### 3. Inicjalizacja bazy danych (migracja)
```bash
# Jeżeli baza danych nie utworzy się sama - utwórz ją
docker exec wykresix-php php bin/console doctrine:database:create --if-not-exists
docker exec wykresix-php php bin/console doctrine:migrations:migrate --no-interaction
```

### 4. Sprawdzenie działania aplikacji
Poprawnie uruchomiona aplikacja będzie dostępna po wpisaniu 
http://localhost:8080 w przeglądarce
---

## Codzienna praca z projektem
Przed przystąpieniem do pracy, ściągnij najnowsze zmiany z repozytorium:
```bash
git pull
```
Następnie uruchom kontenery.
Gdy środowisko zostało już raz skonfigurowane, przy kolejnych uruchomieniach nie trzeba ponownie budować obrazów ani instalować wszystkich pakietów od zera (chyba że zmienił się plik `Dockerfile`).
```bash
docker compose up -d
```
Jeżeli jednak były zmiany w `Dockerfile`, uruchom kontenery z flagą *--build*
```bash
docker compose up -d --build
```

Do sprawdzenia statusu kontenerów można użyć polecenia:
```bash
docker ps
```

Gdy kontenery działają, jeżeli w ostatnich zmianach znalazły się `composer.json` lub `composer.lock`, uruchom composer:
```bash
docker exec wykresix-php composer install
```

A jeżeli dostępne są nowe migracje (zmiany w `./migrations/`):
```bash
docker exec wykresix-php php bin/console doctrine:migrations:migrate --no-interaction
```

Po skończonej pracy z aplikacją można zatrzymać kontenery poleceniem:
```bash
docker compose down
```

### Złóż zmiany (najprostsza wersja)
```bash
# upewnij się, że jesteś na branchu dev
git branch
git add .
# podejrzyj, czy wszystko, co chciałeś, aby zawierał commit zostało dodane
git status
# scommituj i wypchnij zmiany do repo
git commit -m "Moja zmiana"
git push origin dev
```

### Praca z bazą danych

Tworzenie encji
```bash
docker exec -it wykresix-php php bin/console make:entity
```

Tworzenie migracji
```bash
docker exec -it wykresix-php php bin/console make:migration
```

Uruchamianie migracji
```bash
docker exec wykresix-php php bin/console doctrine:migrations:migrate --no-interaction
```
