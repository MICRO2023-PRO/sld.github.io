"""Isolated XAMPP integration checks. Run from the project root."""

import os, re, secrets, subprocess, time, tempfile, urllib.parse, urllib.request, urllib.error, http.cookiejar
from pathlib import Path
from datetime import date, timedelta

php = [
    os.getenv("PHP_BIN", r"C:\xampp\php\php.exe"),
    "-d",
    "upload_tmp_dir=" + str(Path("storage").resolve()),
]
if "gd" not in subprocess.check_output(php + ["-m"], text=True).lower().splitlines():
    php.extend(["-d", "extension=gd"])
Path("storage").mkdir(exist_ok=True)
mysql = [
    os.getenv("MYSQL_BIN", r"C:\xampp\mysql\bin\mysql.exe"),
    "-h127.0.0.1",
    "-u",
    os.getenv("TEST_DB_USER", "root"),
    "-N",
    "--default-character-set=utf8mb4",
]
db = "aurelia_test_" + secrets.token_hex(5)
env = dict(
    os.environ,
    DB_NAME=db,
    DB_USER=os.getenv("TEST_DB_USER", "root"),
    DB_PASS=os.getenv("MYSQL_PWD", ""),
    MAIL_ENABLED="1",
)


def sql(q):
    return subprocess.check_output(mysql, input=("USE " + db + ";" + q).encode()).decode().strip()


class NoFollow(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a):
        return None


class Client:
    def __init__(self):
        self.jar = http.cookiejar.CookieJar()
        self.agent = urllib.request.build_opener(
            NoFollow, urllib.request.HTTPCookieProcessor(self.jar)
        )
        self.token = ""

    def request(self, page, data=None, code=200, match="", headers=None):
        body = (
            urllib.parse.urlencode(dict({"csrf": self.token}, **data), doseq=True).encode()
            if data is not None
            else None
        )
        try:
            request = urllib.request.Request(
                "http://127.0.0.1:8771/?p=" + page, data=body, headers=headers or {}
            )
            r = self.agent.open(request, timeout=8)
        except urllib.error.HTTPError as ex:
            r = ex
        self.location = r.headers.get("Location", "")
        if page.startswith("booking&quote=1"):
            assert r.headers.get("X-Booking-Quote") == "1"
        text = r.read().decode()
        assert r.status == code and match in text, (
            page,
            r.status,
            self.location,
            match,
            text[:500],
        )
        token = re.search('name="csrf" value="([^"]+)"', text)
        if token:
            self.token = token[1]
        return text

    def login(self, email, password):
        self.request("auth/login")
        self.request("auth/login", dict(email=email, password=password), 303)
        self.request("home")
        if not self.token:
            raise AssertionError("missing token")


def cli(*args):
    return (
        subprocess.check_output(php + ["bin/account.php", *args], env=env, text=True)
        .strip()
        .splitlines()[-1]
    )


schema = (
    Path("database/hotel_reservation_system.sql")
    .read_text(encoding="utf-8")
    .replace("hotel_reservation_system", db)
)
subprocess.run(mysql, input=schema.encode(), check=True)
server = None
logs = tempfile.TemporaryFile()
try:
    mailbox = tempfile.TemporaryDirectory()
    env["TEST_INBOX"] = str(Path(mailbox.name, "message.txt"))
    server = subprocess.Popen(
        php
        + [
            "-d",
            "sendmail_path=python tests/capture_mail.py",
            "-d",
            "error_reporting=32767",
            "-d",
            "log_errors=1",
            "-d",
            "error_log=",
            "-S",
            "127.0.0.1:8771",
            "-t",
            "public",
        ],
        env=env,
        stderr=logs,
    )
    time.sleep(0.5)
    assert server.poll() is None
    c = Client()
    homepage = c.request("home", match="<h1>Stay Near<br>Manila Airport</h1>")
    assert "Seventy Five Inn" in homepage
    assert "seventy-five-mark.svg" in homepage
    assert "Aurelia Grand Hotel" not in homepage and "lotus.svg" not in homepage
    assert homepage.count('<main>') == 1
    assert 'class="search panel"' in homepage and 'class="roomcard panel"' in homepage
    assert '<!-- featured-rooms -->' not in homepage and '<!-- search-bar -->' not in homepage
    assert 'href="?p=amenities"' in homepage and "data-amenities-carousel" in homepage
    assert homepage.index('id="amenities"') > homepage.index("Featured Rooms")
    assert homepage.index('id="amenities"') < homepage.index('id="offers"')
    amenities = c.request("amenities", match='<h1 id="amenities-title">Hotel Amenities</h1>')
    assert re.search(r'aria-current="page"\s+href="\?p=amenities"', amenities)
    assert 'href="?p=kornerstone#kornerstone-order-title"' in amenities
    assert 'href="?p=about#about-contact-title"' in amenities
    assert 'class="hero-pane"' not in c.request("rooms")
    # A one-person category must appear when browsing without a party filter.
    sql("INSERT INTO room_categories(name,description,capacity,bed,rate) VALUES ('QA Single Room','Single guest room',1,'Single',2500)")
    single_id = sql("SELECT id FROM room_categories WHERE name='QA Single Room'")
    sql("INSERT INTO rooms(number,category_id,state,is_private) VALUES ('QA-SINGLE'," + single_id + ",'available',0)")
    single_heading = "<h2>QA Single Room</h2>"
    assert single_heading in c.request("rooms")
    fragment = c.request("rooms", headers={"X-Room-Results": "1"}, match=single_heading)
    assert fragment.lstrip().startswith("<div") and "data-room-results" in fragment
    assert "rooms-title" not in fragment and "data-room-reset" in fragment
    assert 'value="1" selected>1 Guest' in c.request("home")
    assert single_heading not in c.request("rooms&people=2&qty=1")
    assert single_heading in c.request("rooms&people=1&qty=1")
    sql("INSERT INTO rooms(number,category_id,state,is_private) VALUES ('QA-SINGLE-2'," + single_id + ",'available',0)")
    assert single_heading in c.request("rooms&people=2&qty=2")
    sql("UPDATE room_categories SET is_private=1 WHERE id=" + single_id)
    assert single_heading not in c.request("rooms")
    sql("DELETE FROM rooms WHERE category_id=" + single_id)
    sql("DELETE FROM room_categories WHERE id=" + single_id)
    print("PASS single-room browsing, explicit guest capacity, multi-room searches and privacy")
    form = c.request("auth/register")
    for field_name in ["name", "email", "password", "confirm", "agree"]:
        assert 'name="' + field_name + '"' in form
    assert "Verify your Gmail" not in form and 'name="code"' not in form
    email = "aurelia.test." + secrets.token_hex(6) + "@example.org"
    pw = secrets.token_hex(10)
    registration = dict(name="Test Guest", email=email, password=pw, confirm=pw, agree=1)
    c.request("auth/register", dict(registration, csrf="bad"), 422)
    c.request("auth/register", dict(registration, email="invalid"), match="valid email")
    without_agreement = dict(registration)
    without_agreement.pop("agree")
    c.request("auth/register", without_agreement, match="accept the hotel policies")
    c.request("auth/register", dict(registration, confirm="different-password"), match="Passwords do not match")
    c.request("auth/register", dict(registration, password="short", confirm="short"), match="12")
    assert sql("SELECT COUNT(*) FROM users") == "0"
    c.request("auth/register", dict(registration, role="admin"), 303)
    assert urllib.parse.unquote(c.location) == "?p=auth/login"
    assert sql("SELECT r.name FROM user_roles x JOIN roles r ON r.id=x.role_id") == "customer"
    assert sql("SELECT name FROM guests WHERE user_id IS NOT NULL") == "Test Guest"
    stored_hash = sql("SELECT password_hash FROM users")
    assert stored_hash != pw and stored_hash.startswith("$2")
    assert not Path(env["TEST_INBOX"]).exists()
    c.request("auth/register", registration, match="already registered")
    print("PASS single-form registration, all email providers, validation, password hashing and customer role")
    c.request("auth/login", dict(email=email, password="incorrect"), match="Invalid email")
    c.login(email, pw)
    c.request("admin/dashboard", code=403)
    c.request("auth/logout", dict(csrf="bad"), 422)
    c.request("auth/logout", {}, 303)
    assert urllib.parse.unquote(c.location) == "?p=auth/login"
    c.request("auth/login", match='id="sign-in"')
    c.request("customer/dashboard", code=303)
    c.request("auth/forgot")
    c.request("auth/forgot", dict(email=email), 303)
    reset = cli("reset", email).split("?p=")[1]
    c.request(reset)
    pw = secrets.token_hex(10)
    c.request(reset, dict(password=pw, confirm=pw), 303)
    c.request(reset, dict(password=pw, confirm=pw), match="invalid or expired")
    c.login(email, pw)
    admin = Client()
    apw = cli("init", "manager@example.org")
    admin.login("manager@example.org", apw)
    admin.request("admin/settings", match="Connect Gmail")
    admin.request(
        "admin/settings",
        dict(action="sender", current="wrong"),
        422,
        match="Check your hotel admin password",
    )
    admin.request(
        "admin/settings",
        dict(action="sender", current=apw, sender="test@example.org", app_password="fake"),
        422,
        match="Google App Password",
    )
    assert sql("SELECT COUNT(*) FROM users") == "2"
    print(
        "PASS signup, duplicate, login, permissions, CSRF, logout, reset, one-use expiry and admin setup"
    )
    today = date.fromisoformat(sql("SELECT CURDATE()"))
    checkin = today + timedelta(days=25)
    checkout = checkin + timedelta(days=4)
    search = dict(arrival=checkin, departure=checkout, people=8, qty=4)

    def step(data, code=303):
        view = c.request("booking")
        nonce = re.search('name="nonce" value="([^"]+)"', view)[1]
        return c.request("booking", dict(nonce=nonce, **data), code)

    # One of the three executive suites is held by the seeded pending booking.
    stay = dict(
        arrival=today + timedelta(days=4), departure=today + timedelta(days=5), people=1, qty=3
    )
    c.request("booking&id=2", code=303)
    selected = c.request("booking", match='type="hidden" name="category_id" value="2"')
    assert 'class="booking-room"' in selected and 'type="radio"' not in selected
    admin.request("booking&id=2", code=303)
    assert 'type="radio"' not in admin.request("booking", match='class="booking-room"')
    admin.request("booking&new=1", code=303)
    admin.request("booking", match='role="radiogroup"')
    if os.getenv("TEST_DATES") == "1":
        import json

        screens = {page: c.request(page) for page in ["home", "rooms", "details&id=2", "booking"]}
        screens.update(
            {
                page: admin.request(page)
                for page in ["admin/calendar", "admin/reports", "admin/reservations&id=5"]
            }
        )
        subprocess.run(["node", "tests/dates.js"], input=json.dumps(screens).encode(), check=True)

    def live_quote(selection, code=200):
        return c.request("booking&quote=1&" + urllib.parse.urlencode(selection), code=code)

    invalid = live_quote(stay, 422)
    assert "Only 2 rooms" in invalid and "Estimated total" in invalid
    assert "Use 2 rooms" in invalid and "₱31,239" in invalid
    blocked = step(stay, 422)
    assert (
        "Booking Details" in blocked
        and re.search(r"data-continue\s+disabled", blocked)
        and "Use 2 rooms" in blocked
    )
    assert "₱10,413" in live_quote(dict(stay, qty=1))
    assert "₱20,826" in live_quote(dict(stay, qty=2, people=1))
    assert "₱20,826" in live_quote(dict(stay, qty=2, people=4))
    assert "Use 2 rooms" in live_quote(dict(stay, people=4, qty=1), 422)
    assert "Only 2 rooms" in live_quote(dict(stay, people=3), 422)
    assert "1–90 nights" in live_quote(dict(stay, departure=stay["arrival"]), 422)
    step(dict(stay, qty=1))
    c.request("booking", match="2. Guest Information")
    step(dict(back=1))
    c.request("booking", match="₱10,413")
    assert sql("SELECT COUNT(*) FROM reservations") == "6"
    print("PASS booking details, occupancy and stock conflicts, correction, date errors and totals")
    # Reproduce two different suites held for different portions of a 17-night visit.
    first = today + timedelta(days=2)
    last = first + timedelta(days=17)
    sql(
        "UPDATE reservations SET departure=DATE_ADD(departure,INTERVAL 1 DAY) WHERE id=5;"
        "INSERT INTO reservation_rooms VALUES (5,5,'Executive Suite',8900);"
        "INSERT INTO room_nights VALUES (5,'" + first.isoformat() + "',5)"
    )
    visit = dict(arrival=first, departure=last, qty=2, people=3, category_id=2)
    estimate = live_quote(visit, 422)
    assert "17 nights" in estimate and "Only 1 room" in estimate and "Use 1 room" in estimate
    assert "₱8,900 × 2 rooms × 17 nights" in estimate
    for line in ["₱302,600", "₱45,390", "₱30,865.20", "₱12,860.50", "₱300,935.70"]:
        assert line in estimate, line
    assert 'data-arrival="' + (first + timedelta(days=1)).isoformat() + '"' in estimate
    shifted = dict(visit, arrival=first + timedelta(days=1), departure=last + timedelta(days=1))
    assert "₱300,935.70" in live_quote(shifted)
    assert "Room selection changed" in live_quote(dict(visit, category_id=1), 422)
    step(dict(visit, category_id=1), 422)
    step(visit, 422)
    c.request("booking&id=3", code=303)
    assert "₱436,187.70" in live_quote(dict(visit, category_id=3))
    c.request("booking&id=1", code=303)
    assert "₱199,496.70" in live_quote(dict(visit, category_id=1))
    step(dict(visit, category_id=1))
    guest_step = c.request("booking", match="2. Guest Information")
    assert "Deluxe Room" in guest_step and "₱199,496.70" in guest_step
    step(dict(back=1))
    assert 'type="hidden" name="category_id" value="1"' in c.request("booking")
    sql(
        "DELETE FROM room_nights WHERE reservation_id=5 AND room_id=5;"
        "UPDATE reservations SET departure=DATE_SUB(departure,INTERVAL 1 DAY) WHERE id=5;"
        "DELETE FROM reservation_rooms WHERE reservation_id=5 AND room_id=5"
    )
    print(
        "PASS multi-night room estimates, full-stay availability, alternate dates and switching categories"
    )
    c.request("booking&id=1", code=303)
    assert "₱99,403.20" in live_quote(dict(search, category_id=1))
    step(dict(search, category_id=1))
    step(dict(name="Sample", email=email, phone="+63 926 555 1234", requests="Quiet room"))
    step(dict(method="Pay at hotel"))
    c.request("booking", match="₱9,940.32")
    step(dict(agree=1, total=1), 422)
    step(dict(agree=1, total=1, receipt="TEST-CUSTOMER", verified_dp=1))
    booking = sql("SELECT MAX(id) FROM reservations")
    assert sql("SELECT total FROM reservations WHERE id=" + booking) == "99403.20"
    assert sql("SELECT COUNT(*) FROM room_nights WHERE reservation_id=" + booking) == "16"
    c.request("confirmation&id=" + booking, match="Booking received")
    c.request("confirmation&id=" + booking + "&download=1", match="Quiet room")
    c.request("confirmation&id=1", code=404)
    c.request("rooms&" + urllib.parse.urlencode(search), match="0 room types found")
    c.request(
        "rooms&"
        + urllib.parse.urlencode(
            dict(search, arrival=checkout, departure=checkout + timedelta(days=1))
        ),
        match="1 room type found",
    )
    c.request("booking&id=1", code=303)
    step(search, 422)
    assert sql("SELECT COUNT(*) FROM reservations") == "7"
    print(
        "PASS four-step booking, totals, discount, ownership, confirmation, overlap and adjacent dates"
    )
    for page in ["dashboard", "payments", "reservations", "profile", "settings", "notifications"]:
        c.request("customer/" + page)
    c.request("customer/profile", dict(name="Test Guest", phone="09175551234"), 303)
    c.request("customer/reservations&id=1", code=404)
    manage = "customer/reservations&id=" + booking
    c.request(manage, dict(kind="modification", details="Add a late arrival note"), 303)
    c.request(manage, dict(kind="cancellation", details="Please cancel"), 422)
    c.request("customer/notifications", match="under review")
    c.request("customer/notifications", {}, 303)
    assert sql("SELECT COUNT(*) FROM notifications WHERE read_at IS NULL") == "0"
    print("PASS customer screens, profile, notifications, requests and access isolation")
    for page in [
        "dashboard",
        "reservations",
        "payments",
        "guests",
        "guests&id=1",
        "rooms",
        "rooms&room=1",
        "rooms&category=1",
        "settings",
        "calendar",
        "calendar&mode=day",
        "calendar&mode=month",
        "reports",
    ]:
        admin.request("admin/" + page)
    admin.request("admin/reports&csv=1", match="Occupied nights")
    admin.request(
        "admin/guests&id=1",
        dict(name="Ella", email="ella@example.org", phone="09175551234", notes="VIP"),
        303,
    )
    admin.request("admin/reservations&open=1", match="Sample")
    edit = "admin/reservations&id=" + booking
    admin.request(
        edit,
        dict(
            action="edit",
            name="Sample",
            email=email,
            phone="09175551234",
            requests="Late arrival",
            category_id=1,
            approve=1,
            **search,
        ),
        303,
    )
    admin.request(edit, dict(action="confirmed"), 422)
    deposit_page = "admin/payments&id=" + booking
    admin.request(deposit_page, match="TEST-CUSTOMER")
    verify = dict(status="deposit", amount="9940.32", evidence="QA receipt", verified=1)
    admin.request(deposit_page, dict(verify, status="paid", amount="99403.20"), 422)
    admin.request(deposit_page, dict(verify, amount="0.01"), 422)
    admin.request(deposit_page, verify, 303)
    admin.request(deposit_page, verify, 422)
    admin.request(deposit_page, match="₱89,462.88")
    admin.request(edit, dict(action="confirmed"), 303)
    admin.request(edit, dict(action="checked-in"), 422)
    admin.request(edit, match="Late arrival")
    c.request(manage, dict(kind="cancellation", details="Plans changed"), 303)
    admin.request(edit, dict(action="cancelled"), 303)
    assert sql("SELECT COUNT(*) FROM room_nights WHERE reservation_id=" + booking) == "0"
    c.request(manage, match="Accepted")
    admin.request(deposit_page, dict(verify, status="refunded", amount="99403.20"), 422)
    admin.request(deposit_page, dict(verify, status="refunded"), 303)
    assert (
        sql(
            "SELECT SUM(IF(status='deposit',amount,-amount)) FROM payment_events WHERE status IN ('deposit','refunded') AND payment_id=(SELECT id FROM payments WHERE reservation_id="
            + booking
            + ")"
        )
        == "0.00"
    )
    admin.request("admin/reservations&id=5", dict(action="checked-in"), 303)
    pay = "admin/payments&id=5"
    admin.request(pay, match="Manual Verification")
    admin.request(pay, dict(status="paid", amount="13806.00", evidence="Test only"), 422)
    admin.request(
        pay, dict(status="paid", amount="13806.00", evidence="Test only", verified=1), 303
    )
    admin.request("confirmation&id=5&invoice=1", match="Invoice #")
    admin.request("admin/reservations&id=5", dict(action="checked-out"), 303)
    admin.request(
        pay, dict(status="refunded", amount="13806.00", evidence="Test only", verified=1), 303
    )
    assert sql("SELECT status FROM payments WHERE reservation_id=5") == "refunded"
    print(
        "PASS admin screens, calendar, guest edits, CSV, booking transitions, requests, payments, invoice and refund"
    )
    rooms = "admin/rooms"
    # Category deletion must preserve rooms, reservations, reviews and shared assets.
    sql("INSERT INTO room_categories(name,description,capacity,bed,area,rate) VALUES ('Unused QA Category','Temporary category',2,'King',35,5000)")
    unused=sql("SELECT id FROM room_categories WHERE name='Unused QA Category'")
    sql("INSERT INTO room_images(category_id,path) VALUES ("+unused+",'assets/images/deluxe.jpg');"
        "INSERT INTO room_amenities(category_id,amenity_id) VALUES ("+unused+",1)")
    admin.request(rooms,match='Delete Category')
    admin.request(rooms+'&category='+unused,match='Delete the Unused QA Category')
    c.request(rooms,dict(action='delete-category',id=unused),403)
    admin.request(rooms,dict(action='delete-category',id=unused,csrf='bad'),422)
    assert sql('SELECT COUNT(*) FROM room_categories WHERE id='+unused)=='1'
    admin.request(rooms,dict(action='delete-category',id=1),422,match='Remove or reassign')
    assert sql('SELECT COUNT(*) FROM rooms WHERE category_id=1')=='4'
    admin.request(rooms,dict(action='delete-category',id=0),422)
    sql("INSERT INTO reviews(reservation_id,category_id,rating,body) SELECT id,"+unused+",5,'Category history check' FROM reservations WHERE id NOT IN (SELECT reservation_id FROM reviews) LIMIT 1")
    admin.request(rooms,dict(action='delete-category',id=unused),422,match='guest reviews')
    assert sql('SELECT COUNT(*) FROM room_categories WHERE id='+unused)=='1'
    assert sql('SELECT COUNT(*) FROM reviews WHERE category_id='+unused)=='1'
    sql('DELETE FROM reviews WHERE category_id='+unused)
    admin.request(rooms,dict(action='delete-category',id=unused),303)
    assert sql('SELECT COUNT(*) FROM room_categories WHERE id='+unused)=='0'
    assert sql('SELECT COUNT(*) FROM room_images WHERE category_id='+unused)=='0'
    assert sql('SELECT COUNT(*) FROM room_amenities WHERE category_id='+unused)=='0'
    assert Path('public/assets/images/deluxe.jpg').is_file()
    assert sql("SELECT COUNT(*) FROM audit_logs WHERE action='inventory.delete-category' AND detail='"+unused+"'")=='1'
    admin.request(rooms,dict(action='delete-category',id=unused),422,match='no longer exists')
    print('PASS category deletion, dependency protection, CSRF, permissions, cleanup and audit history')

    admin.request(rooms + "&room=6", match="Room visibility")

    def set_private(room_id, private):
        admin.request(
            rooms,
            dict(
                action="room",
                id=room_id,
                number=room_id + 496,
                category_id=2,
                state="available",
                is_private=int(private),
            ),
            303,
        )

    held = sql("SELECT COUNT(*) FROM room_nights WHERE room_id=6")
    assert int(held) > 0
    c.request("booking&id=2", code=303)
    set_private(5, True)
    assert "Executive Suite" in c.request("rooms&all=1")
    assert "Only 2 rooms" in live_quote(dict(search, category_id=2, qty=3), 422)
    set_private(6, True)
    set_private(7, True)
    admin.request(rooms + "&room=6", match='value="1" selected>Private')
    assert sql("SELECT COUNT(*) FROM room_nights WHERE room_id=6") == held
    for page in ["home", "rooms&all=1", "rooms&all=1&type[]=2"]:
        assert "Executive Suite" not in c.request(page)
    for page in ["details&id=2", "booking", "booking&id=2"]:
        c.request(page, code=404)
    c.request("booking&id=1", code=303)
    assert "Executive Suite" not in c.request("booking")
    live_quote(dict(search, category_id=2), 422)
    for room_id in [5, 6, 7]:
        set_private(room_id, False)
    c.request("details&id=2", match="Executive Suite")
    print("PASS private rooms, direct links, checkout, existing stays and public restoration")
    # A category overrides guest visibility without rewriting room preferences or stays.
    c.request("booking&id=2", code=303)
    set_private(5, True)
    room_flags = sql("SELECT id,is_private FROM rooms WHERE category_id=2 ORDER BY id")
    history = sql("SELECT COUNT(*) FROM reservation_rooms")
    held = sql("SELECT COUNT(*) FROM room_nights")
    c.request(rooms, dict(action="category-visibility", id=2, is_private=1), 403)
    admin.request(rooms, dict(action="category-visibility", id=2, is_private=1, csrf="bad"), 422)
    admin.request(rooms, dict(action="category-visibility", id=2, is_private=2), 422)
    admin.request(rooms, dict(action="category-visibility", id=2, is_private=1), 303)
    assert sql("SELECT is_private FROM room_categories WHERE id=2") == "1"
    admin.request(rooms + "&category=2", match='value="1" selected>Private')
    for page in ["home", "rooms&all=1", "rooms&all=1&type[]=2"]:
        assert "Executive Suite" not in c.request(page)
    for page in ["details&id=2", "booking", "booking&id=2"]:
        c.request(page, code=404)
    c.request("booking&id=1", code=303)
    assert "Executive Suite" not in c.request("booking")
    live_quote(dict(search, category_id=2), 422)
    admin.request("admin/reservations&id=5", match="Reservation")
    assert sql("SELECT id,is_private FROM rooms WHERE category_id=2 ORDER BY id") == room_flags
    assert sql("SELECT COUNT(*) FROM reservation_rooms") == history
    assert sql("SELECT COUNT(*) FROM room_nights") == held
    admin.request(rooms, dict(action="category-visibility", id=2, is_private=0), 303)
    assert sql("SELECT id,is_private FROM rooms WHERE category_id=2 ORDER BY id") == room_flags
    c.request("details&id=2", match="Executive Suite")
    assert "Executive Suite" in c.request("rooms&all=1")
    set_private(5, False)
    print("PASS category visibility, direct links, stale drafts, permissions and preserved room/stay data")
    admin.request(rooms, dict(action="room", number=899, category_id=1, state="available"), 303)
    room = sql("SELECT id FROM rooms WHERE number='899'")
    admin.request(
        rooms, dict(action="room", id=room, number=899, category_id=1, state="maintenance"), 303
    )
    admin.request(rooms + "&room=" + room, match="Delete Room")
    admin.request(rooms, dict(action="delete", id=room), 303)
    admin.request(rooms, dict(action="delete", id=1), 422)
    admin.request(rooms + "&room=1", match="Archive Room")
    history_before = sql("SELECT COUNT(*) FROM reservation_rooms WHERE room_id=1")
    admin.request(rooms, dict(action="archive", id=6), 422, match="active reservation")
    assert sql("SELECT state FROM rooms WHERE id=6") != "archived"
    c.request(rooms, dict(action="archive", id=1), 403)
    admin.request(rooms, dict(action="archive", id=1, csrf="bad"), 422)
    admin.request(rooms, dict(action="archive", id=1), 303)
    assert sql("SELECT state FROM rooms WHERE id=1") == "archived"
    assert sql("SELECT COUNT(*) FROM reservation_rooms WHERE room_id=1") == history_before
    assert 'href="?p=admin/rooms&room=1"' not in admin.request(rooms)
    assert 'href="?p=admin/rooms&room=1"' in admin.request(rooms + "&archived=1")
    admin.request(rooms + "&room=1", match="To restore it")
    admin.request(
        rooms,
        dict(action="room", id=1, number="301", category_id=1, state="available"),
        303,
    )
    assert sql("SELECT state FROM rooms WHERE id=1") == "available"
    assert 'href="?p=admin/rooms&room=1"' in admin.request(rooms)
    print("PASS room removal controls, archiving, active stays, history, permissions and restoration")
    admin.request(
        rooms, dict(action="room", id=9, number=702, category_id=3, state="maintenance"), 422
    )
    admin.request(
        rooms,
        dict(
            action="category",
            id=2,
            rate="15000",
            description="Updated",
            capacity=3,
            name="Executive",
            bed="King",
            amenity="Bathtub",
        ),
        303,
    )
    assert sql("SELECT rate FROM room_categories WHERE id=2") == "15000.00"
    staff = Client()
    admin.request(
        "admin/settings",
        dict(
            action="staff",
            name="Reception",
            title="Operations",
            email="staff@example.org",
            password=pw,
            confirm=pw,
        ),
        303,
    )
    staff.login("staff@example.org", pw)
    staff.request("admin/dashboard")
    assert "Create Staff Account" not in staff.request("admin/settings")
    assert "Connect Gmail" not in staff.request("admin/settings")
    c.request("booking&new=1", code=403)
    c.request("booking&id=1&guest_id=1", code=403)

    def manual_step(operator, code=303, **data):
        page = operator.request("booking")
        nonce = re.search('name="nonce" value="([^"]+)"', page)[1]
        operator.request("booking", dict(nonce=nonce, **data), code)

    admin.request("admin/reservations", match="Create Reservation")
    admin.request("booking&new=1", code=303)
    manual_step(
        admin, category_id=1, arrival=today, departure=today + timedelta(days=1), qty=1, people=1
    )
    admin.request("booking", match="Find an existing guest")
    manual_step(admin, name="QA Walkin", email="walkin@example.org", phone="09175551234")
    manual_step(admin, method="Pay at hotel")
    manual_step(admin, code=422, agree=1, receipt="TEST-WALKIN")
    assert sql("SELECT COUNT(*) FROM guests WHERE name='QA Walkin'") == "0"
    manual_step(admin, agree=1, receipt="TEST-WALKIN", verified_dp=1)
    assert "admin/reservations&id=" in urllib.parse.unquote(admin.location)
    walkin = admin.location.split("id=")[-1]
    admin.request("admin/reservations&id=" + walkin, match="Check In")
    assert (
        sql(
            "SELECT COUNT(*) FROM reservations r JOIN guests g ON r.guest_id=g.id JOIN payments p ON p.reservation_id=r.id JOIN room_nights n ON n.reservation_id=r.id WHERE g.user_id IS NULL AND g.name='QA Walkin' AND r.status='confirmed' AND p.status='pending'"
        )
        == "1"
    )
    c.request("confirmation&id=" + walkin, code=404)
    walkpay = "admin/payments&id=" + walkin
    admin.request("admin/payments&pay=deposit%20paid", match="QA Walkin")
    admin.request(walkpay, match="Record Remaining Balance")
    admin.request(walkpay, dict(verify, status="paid", amount="6212.70"), 303)
    assert (
        sql(
            "SELECT SUM(e.amount) FROM payment_events e JOIN payments p ON p.id=e.payment_id WHERE p.reservation_id="
            + walkin
            + " AND e.status IN ('deposit','paid')"
        )
        == "6903.00"
    )
    admin.request("confirmation&id=" + walkin + "&invoice=1", match="Invoice #")
    gid = sql("SELECT id FROM guests WHERE email='" + email + "'")
    staff.request("booking&new=1&guest_id=" + gid, code=303)
    staff.request("booking", match="Existing guest")
    staff.request("booking&id=1", code=303)
    manual_step(
        staff,
        category_id=1,
        arrival=today + timedelta(days=75),
        departure=today + timedelta(days=77),
        qty=1,
        people=2,
    )
    staff.request("booking&q=" + urllib.parse.quote(email), match="Use Profile")
    manual_step(staff, profile=gid)
    staff.request("booking", match="Linked to guest")
    manual_step(staff, name="QA Linked", email=email, phone="09175551234")
    manual_step(staff, method="Bank transfer")
    manual_step(staff, agree=1, receipt="TEST-LINKED", verified_dp=1)
    linked = staff.location.split("id=")[-1]
    c.request("confirmation&id=" + linked, match="QA Linked")
    assert sql("SELECT status FROM payments WHERE reservation_id=" + linked) == "pending"
    assert sql("SELECT COUNT(*) FROM guests WHERE name='QA Linked'") == "0"
    assert sql("SELECT COUNT(*) FROM audit_logs WHERE action='reservation.manual'") == "2"
    print("PASS manual walk-in, linked guest, booking ownership, inventory and payment states")
    admin.request("admin/settings", dict(action="toggle", id=3), 303)
    staff.request("admin/dashboard", code=303)
    print(
        "PASS room CRUD, history protection, inventory changes, category updates and staff deactivation"
    )
    racers = [
        subprocess.Popen(
            php + ["tests/race.php"], env=env, stdin=subprocess.PIPE, stdout=subprocess.PIPE
        )
        for i in range(2)
    ]
    for proc in racers:
        assert proc.stdout.readline().strip() == b"ready"
    for proc in racers:
        proc.stdin.write(b"go\n")
        proc.stdin.flush()
    results = [proc.communicate(timeout=10)[0].strip() for proc in racers]
    assert sorted(results) == [b"reserved", b"unavailable"], results
    assert sql("SELECT COUNT(*) FROM reservations WHERE guest_name='QA Race'") == "1"
    assert (
        sql(
            "SELECT COUNT(*) FROM reservation_rooms x JOIN reservations r ON r.id=x.reservation_id WHERE guest_name='QA Race'"
        )
        == "3"
    )
    assert (
        sql(
            "SELECT COUNT(*) FROM room_nights n JOIN reservations r ON r.id=n.reservation_id WHERE guest_name='QA Race'"
        )
        == "6"
    )
    assert (
        sql(
            "SELECT p.status FROM payments p JOIN reservations r ON r.id=p.reservation_id WHERE guest_name='QA Race'"
        )
        == "pending"
    )
    print("PASS two independent PHP processes competing for last 3 suites, one booking committed")

    def upload(image, category_id=2):
        fields = dict(
            action="category",
            id=category_id,
            rate="18000",
            description="New photo",
            capacity=3,
            name="Executive" if category_id else "Category without room size",
            bed="King",
            csrf=admin.token,
        )
        boundary = secrets.token_hex(10)
        body = b"".join(
            f'--{boundary}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode()
            for k, v in fields.items()
        )
        body += (
            f'--{boundary}\r\nContent-Disposition: form-data; name="photo"; filename="photo.jpg"\r\nContent-Type: image/jpeg\r\n\r\n'.encode()
            + image
            + f"\r\n--{boundary}--\r\n".encode()
        )
        req = urllib.request.Request(
            "http://127.0.0.1:8771/?p=admin/rooms",
            body,
            {"Content-type": "multipart/form-data; boundary=" + boundary},
        )
        try:
            r = admin.agent.open(req)
        except urllib.error.HTTPError as ex:
            r = ex
        return r.status

    assert upload(b"plain text") == 422
    assert sql("SELECT rate FROM room_categories WHERE id=2") == "15000.00"
    assert upload(Path("public/assets/images/executive.jpg").read_bytes()) == 303
    photo = sql("SELECT path FROM room_images WHERE category_id=2 ORDER BY id DESC LIMIT 1")
    assert re.fullmatch("uploads/[a-f0-9]{32}.jpg", photo)
    assert Path("public", photo).read_bytes().startswith(b"\xff\xd8")
    Path("public", photo).unlink()
    sql("DELETE FROM room_images WHERE path='" + photo + "'")
    # Exercise the real upload endpoint at and immediately above the pixel limit.
    for width, expected in [(4001, 422), (4000, 303)]:
        image = subprocess.check_output(
            php + ["-r", f"$im=imagecreatetruecolor({width},3500);imagejpeg($im,null,75);"]
        )
        assert upload(image) == expected
        if expected == 303:
            photo = sql("SELECT path FROM room_images WHERE category_id=2 ORDER BY id DESC LIMIT 1")
            Path("public", photo).unlink()
            sql("DELETE FROM room_images WHERE path='" + photo + "'")
    print("PASS 14-megapixel upload accepted and larger image rejected")
    assert upload(Path("public/assets/images/executive.jpg").read_bytes(), 0) == 303
    new_category = sql("SELECT id FROM room_categories WHERE name='Category without room size'")
    assert sql("SELECT area IS NULL FROM room_categories WHERE id=" + new_category) == "1"
    assert 'name="area"' not in admin.request("admin/rooms&category=" + new_category)
    assert "Room size" not in c.request("details&id=2")
    new_photo = sql("SELECT path FROM room_images WHERE category_id=" + new_category)
    admin.request("admin/rooms", dict(action="delete-category", id=new_category), 303)
    Path("public", new_photo).unlink()
    print("PASS category creation and editing without room size")
    admin.request(
        "admin/settings",
        dict(
            action="hotel",
            name="Aurelia Grand Hotel",
            email="stay@example.org",
            phone="09175551234",
            address="Makati",
            policy="Check in 2pm",
            cancellation="Contact us",
            tax_pct="10",
            fee_pct="3",
            notify="on",
        ),
        303,
    )
    assert sql("SELECT tax_pct FROM hotel_settings") == "10.00"
    c.request(
        "customer/settings", dict(changePassword=1, current=pw, password=apw, confirm=apw), 303
    )
    c.request("customer/dashboard", code=303)
    print(
        "PASS upload validation, rollback, photo re-encoding, policy settings and password change"
    )
    if os.getenv("QA_PREVIEW") == "1":
        print("Loopback QA preview on 8771. Both disposable accounts use", apw, flush=True)
        input("Press Enter to close the temporary site.")
finally:
    if server:
        server.terminate()
        server.wait()
    mailbox.cleanup()
    assert re.fullmatch("aurelia_test_[a-f0-9]{10}", db)
    subprocess.run(mysql + ["-e", "DROP DATABASE " + db], check=True)
    logs.seek(0)
    issues = [
        line
        for line in logs.read().decode(errors="replace").splitlines()
        if re.search("PHP (Warning|Notice|Deprecated|Fatal error)|PDOException", line)
    ]
    logs.close()
    assert not issues, issues[:5]
