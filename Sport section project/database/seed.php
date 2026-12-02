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

echo 'Done.' . PHP_EOL;
