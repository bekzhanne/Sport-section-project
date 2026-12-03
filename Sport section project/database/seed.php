<?php
// Demo data seeder. Run from the app folder AFTER schema.sql (clean install) or migrations (upgrade):
//   php database/seed.php
// Safe to run repeatedly: every insert is keyed by email/slug and existing rows are left alone.
// Demo password comes from the SEED_PASSWORD environment variable (default documented in README).
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../includes/db.php';

$pdo = db();
$password = getenv('SEED_PASSWORD') ?: 'Demo12345!';

// 1. Demo accounts: one admin (also the news author) and two regular members.
$accounts = [
    ['Culturist Admin', 'admin@kbtu-culturist.local', 1],
    ['Aruzhan Demo', 'aruzhan@kbtu-culturist.local', 0],
    ['Bekzat Demo', 'bekzat@kbtu-culturist.local', 0],
];
$insertUser = $pdo->prepare('INSERT IGNORE INTO users (name, email, password_hash, is_admin) VALUES (?, ?, ?, ?)');
foreach ($accounts as [$name, $email, $isAdmin]) {
    $insertUser->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $isAdmin]);
    echo ($insertUser->rowCount() ? 'created ' : 'kept    ') . $email . PHP_EOL;
}

$authorId = (int) $pdo->query("SELECT id FROM users WHERE email = 'admin@kbtu-culturist.local'")->fetchColumn();

// 2. Instructor and venue details for databases upgraded by migration 002 (which only knows names).
$instructorDetails = [
    'Alex Morgan' => ['Strength & conditioning', 'Certified strength coach focused on safe technique and steady progression for beginners and experienced lifters alike.'],
    'Amina Sadykova' => ['Yoga & mobility', 'Yoga teacher with a background in physiotherapy; her classes balance mobility, breathing, and recovery.'],
    'Daniyar Karimov' => ['Boxing', 'Former national-level amateur boxer who teaches footwork, defence, and conditioning in a disciplined, friendly group.'],
    'Timur Nurlan' => ['Basketball', 'University team coach who builds shooting fundamentals, team play, and game sense.'],
    'Arman Bek' => ['Football', 'Football coach who runs inclusive sessions for every level, from ball control drills to full matches.'],
    'Madina Kassen' => ['Swimming', 'Swimming instructor and lifeguard who helps students improve technique, breathing, and endurance.'],
    'Nursultan Ali' => ['Volleyball', 'Volleyball player and coach specialising in serves, positioning, and team coordination.'],
    'Dana Ospan' => ['Functional fitness', 'Functional training coach who designs adaptable circuits combining strength, balance, and cardio.'],
];
$updateInstructor = $pdo->prepare("UPDATE instructors SET specialty = ?, bio = ? WHERE name = ? AND bio = ''");
foreach ($instructorDetails as $name => [$specialty, $bio]) {
    $updateInstructor->execute([$specialty, $bio, $name]);
}

$venueDetails = [
    'KBTU Sports Hall · Gym 1' => ['Tole bi 59, Almaty — Sports Hall, ground floor', 'Free weights, racks, and machines for strength training.'],
    'KBTU Sports Hall · Studio 1' => ['Tole bi 59, Almaty — Sports Hall, 2nd floor', 'Open studio for functional and circuit training.'],
    'KBTU Sports Hall · Studio 2' => ['Tole bi 59, Almaty — Sports Hall, 2nd floor', 'Quiet studio with mats for yoga and stretching.'],
    'KBTU Sports Hall · Ring' => ['Tole bi 59, Almaty — Sports Hall, ground floor', 'Boxing ring with heavy bags and a conditioning area.'],
    'KBTU Sports Hall · Court 1' => ['Tole bi 59, Almaty — Sports Hall, main court', 'Indoor basketball court.'],
    'KBTU Sports Hall · Court 2' => ['Tole bi 59, Almaty — Sports Hall, second court', 'Indoor volleyball court.'],
    'KBTU Sports Ground' => ['Tole bi 59, Almaty — outdoor ground behind the main building', 'Outdoor artificial-turf football pitch.'],
    'KBTU Pool' => ['Tole bi 59, Almaty — Sports Hall, basement level', '25-metre indoor swimming pool.'],
];
$updateVenue = $pdo->prepare("UPDATE venues SET address = ?, description = ? WHERE name = ? AND description = ''");
foreach ($venueDetails as $name => [$address, $description]) {
    $updateVenue->execute([$address, $description, $name]);
}

// 3. News: published articles dated relative to today, plus one draft that must stay hidden.
$news = [
    ['which-protein-to-choose', 'Which protein should you choose to achieve your goals?', 'static/img/news-1.jpg', -20,
        "Whey, casein, or plant-based? Each protein source digests at a different speed and suits a different goal.\n\nWhey is absorbed quickly and works well after training. Casein releases amino acids slowly, which makes it a common choice before sleep. Plant blends (pea, rice, soy) are a good option for students who avoid dairy.\n\nFor most people training two to four times a week, regular meals already cover the daily need. Talk to your section instructor before adding supplements, and remember that sleep and consistency matter more than any powder."],
    ['almaty-marathon-2026', 'Almaty Marathon 2026: KBTU running group registration', 'static/img/news-2.jpg', -12,
        "The Almaty Marathon is coming back this spring, and KBTU culturist is putting together a university running group.\n\nWe will meet twice a week for structured runs: one interval session at the KBTU Sports Ground and one long run along the city routes. The group is open to beginners aiming for the 10 km distance as well as experienced runners preparing for the full marathon.\n\nRegister for the group through the Functional fitness section page, and follow our news for training plans and meeting times."],
    ['creatine-benefits-and-uses', 'Creatine: benefits and uses', 'static/img/news-3.jpg', -6,
        "Creatine is one of the most researched supplements in sport. It helps muscles regenerate energy during short, intense efforts such as sprints, lifts, and jumps.\n\nThe usual approach is a small daily dose taken with water; loading phases are optional. Drink enough fluids and keep in mind that creatine is not a replacement for good training and nutrition.\n\nIf you have health conditions or take medication, consult a doctor first."],
    ['new-semester-schedule', 'New semester schedule is live', 'static/img/sport-sections.jpg', -2,
        "Class schedules for all eight sport sections are now open for booking.\n\nJoin a section from its page, then reserve a place in an upcoming class. Places are limited by the capacity of each hall, so book early for popular evening slots.\n\nYou can cancel a booking from your profile at any time before the class starts."],
    ['gym-renovation-draft', 'Gym 1 renovation plans (draft)', 'static/img/gyms.jpg', null,
        "Draft article: details of the Gym 1 equipment upgrade will be published after approval."],
];
$insertNews = $pdo->prepare(
    'INSERT IGNORE INTO news_articles (author_id, slug, title, body, image_path, is_published, published_at)
     VALUES (?, ?, ?, ?, ?, ?, ?)'
);
foreach ($news as [$slug, $title, $image, $daysAgo, $body]) {
    $publishedAt = $daysAgo === null ? null : date('Y-m-d 10:00:00', strtotime($daysAgo . ' days'));
    $insertNews->execute([$authorId, $slug, $title, $body, $image, $daysAgo === null ? 0 : 1, $publishedAt]);
    echo ($insertNews->rowCount() ? 'created ' : 'kept    ') . 'news/' . $slug . PHP_EOL;
}

// 4. Demo activity for the admin reports: more members, memberships (one of them cancelled),
//    past and upcoming classes, bookings and cancellations, one full class, and classes,
//    an instructor and a gym with nothing booked, so reports also show zeros.
//    Dates are relative to the day of seeding. The block runs once: when the demo members
//    already have bookings it is skipped, so a later re-run does not add classes on new dates.
$moreMembers = [
    ['Dias Demo', 'dias@kbtu-culturist.local'],
    ['Madina Demo', 'madina@kbtu-culturist.local'],
    ['Timur Demo', 'timur@kbtu-culturist.local'],
    ['Aigerim Demo', 'aigerim@kbtu-culturist.local'],
    ['Nurlan Demo', 'nurlan@kbtu-culturist.local'],
    ['Saule Demo', 'saule@kbtu-culturist.local'],
];
foreach ($moreMembers as [$name, $email]) {
    $insertUser->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), 0]);
    echo ($insertUser->rowCount() ? 'created ' : 'kept    ') . $email . PHP_EOL;
}

// An instructor and a gym that no section uses yet: they show zeros in the reports and can be deleted in the admin.
$pdo->prepare('INSERT IGNORE INTO instructors (slug, name, specialty, bio) VALUES (?, ?, ?, ?)')
    ->execute(['aliya-seitkali', 'Aliya Seitkali', 'Pilates', 'Pilates instructor joining next semester; no sections assigned yet.']);
$pdo->prepare('INSERT IGNORE INTO venues (name, address, description) VALUES (?, ?, ?)')
    ->execute(['KBTU Sports Hall · Studio 3', 'Tole bi 59, Almaty — Sports Hall, 3rd floor', 'Small studio that no section uses yet.']);

$userIds = [];
foreach ($pdo->query("SELECT id, email FROM users WHERE email LIKE '%@kbtu-culturist.local'") as $row) {
    $userIds[strstr($row['email'], '@', true)] = (int) $row['id'];
}
$sections = [];
foreach ($pdo->query('SELECT id, slug, capacity FROM sports_sections') as $row) {
    $sections[$row['slug']] = ['id' => (int) $row['id'], 'capacity' => (int) $row['capacity']];
}

$members = ['aruzhan', 'bekzat', 'dias', 'madina', 'timur', 'aigerim', 'nurlan', 'saule'];
$memberIds = array_values(array_intersect_key($userIds, array_flip($members)));
$countStmt = $pdo->prepare(
    'SELECT COUNT(*) FROM class_bookings WHERE user_id IN (' . implode(',', array_fill(0, count($memberIds), '?')) . ')'
);
$countStmt->execute($memberIds);

if ((int) $countStmt->fetchColumn() > 0) {
    echo 'kept    demo memberships, classes and bookings (already seeded)' . PHP_EOL;
} else {
    // Active members of each section (by the part of the e-mail before "@").
    $memberships = [
        'strength-training'  => ['aruzhan', 'bekzat', 'dias', 'timur', 'nurlan'],
        'yoga'               => ['aruzhan', 'madina', 'aigerim', 'saule'],
        'boxing'             => ['bekzat', 'dias', 'timur'],
        'basketball'         => ['timur', 'nurlan', 'dias', 'bekzat'],
        'football'           => ['nurlan', 'dias', 'timur', 'bekzat', 'aigerim', 'madina'],
        'swimming'           => ['madina', 'saule'],
        'volleyball'         => ['aigerim', 'saule', 'aruzhan'],
        'functional-fitness' => [],
    ];
    // Members who joined and later left.
    $cancelledMemberships = [['yoga', 'bekzat'], ['functional-fitness', 'madina']];
    // Classes at 18:00, as day offsets from today: negative = past, positive = upcoming.
    $classDays = [
        'strength-training'  => [-21, -14, -7, -2, 5],
        'yoga'               => [-21, -14, -7, -2, 5],
        'boxing'             => [-21, -14, -7, -2, 5],
        'basketball'         => [-21, -14, -7, -2, 5],
        'football'           => [-21, -14, -7, -2, 5],
        'volleyball'         => [-21, -14, -7, -2, 5],
        'swimming'           => [-7, 5],
        'functional-fitness' => [5],
    ];

    $insertMembership = $pdo->prepare('INSERT IGNORE INTO section_memberships (user_id, section_id, status, joined_at) VALUES (?, ?, ?, ?)');
    $insertClass = $pdo->prepare('INSERT IGNORE INTO class_sessions (section_id, starts_at, capacity) VALUES (?, ?, ?)');
    $findClass = $pdo->prepare('SELECT id FROM class_sessions WHERE section_id = ? AND starts_at = ?');
    $insertBooking = $pdo->prepare('INSERT IGNORE INTO class_bookings (user_id, session_id, status, booked_at) VALUES (?, ?, ?, ?)');
    $joinedAt = date('Y-m-d 09:00:00', strtotime('-30 days'));
    $classCount = 0;
    $bookingCount = 0;

    // Creates (or finds) a class and books the given members with the given statuses.
    $addClass = static function (int $sectionId, string $startsAt, int $capacity, array $bookings) use ($insertClass, $findClass, $insertBooking, &$classCount, &$bookingCount): void {
        $insertClass->execute([$sectionId, $startsAt, $capacity]);
        $classCount += $insertClass->rowCount();
        $findClass->execute([$sectionId, $startsAt]);
        $classId = (int) $findClass->fetchColumn();
        $bookedAt = date('Y-m-d H:i:s', strtotime($startsAt . ' -2 days'));
        foreach ($bookings as [$userId, $status]) {
            $insertBooking->execute([$userId, $classId, $status, min($bookedAt, date('Y-m-d H:i:s'))]);
            $bookingCount += $insertBooking->rowCount();
        }
    };

    $pdo->beginTransaction();
    try {
        foreach ($memberships as $slug => $names) {
            if (!isset($sections[$slug])) {
                continue;
            }
            foreach ($names as $name) {
                $insertMembership->execute([$userIds[$name], $sections[$slug]['id'], 'active', $joinedAt]);
            }
        }
        foreach ($cancelledMemberships as [$slug, $name]) {
            if (isset($sections[$slug])) {
                $insertMembership->execute([$userIds[$name], $sections[$slug]['id'], 'cancelled', $joinedAt]);
            }
        }

        foreach ($classDays as $slug => $days) {
            if (!isset($sections[$slug])) {
                continue;
            }
            foreach ($days as $classIndex => $day) {
                $bookings = [];
                foreach ($memberships[$slug] as $memberIndex => $name) {
                    if ($day < 0) {
                        // Past class: most members came, every fourth booking was cancelled.
                        $bookings[] = [$userIds[$name], ($memberIndex + $classIndex) % 4 === 3 ? 'cancelled' : 'booked'];
                    } elseif ($memberIndex % 2 === 0) {
                        // Upcoming class: about half of the members have booked so far.
                        $bookings[] = [$userIds[$name], 'booked'];
                    }
                }
                $startsAt = date('Y-m-d 18:00:00', strtotime(sprintf('%+d days', $day)));
                $addClass($sections[$slug]['id'], $startsAt, $sections[$slug]['capacity'], $bookings);
            }
        }

        // A full upcoming class: 3 places, 3 bookings. Saule (a yoga member without a booking) can try it to see "class is full".
        if (isset($sections['yoga'])) {
            $addClass(
                $sections['yoga']['id'],
                date('Y-m-d 19:00:00', strtotime('+3 days')),
                3,
                [[$userIds['aruzhan'], 'booked'], [$userIds['madina'], 'booked'], [$userIds['aigerim'], 'booked']]
            );
        }

        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }

    echo "created demo memberships, $classCount classes and $bookingCount bookings" . PHP_EOL;
}

echo 'Done.' . PHP_EOL;
