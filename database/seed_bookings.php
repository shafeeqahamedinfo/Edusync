<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/ClassroomBookingService.php';

$db = getDBConnection();
$existingCount = (int)$db->query("SELECT COUNT(*) FROM classroom_bookings")->fetchColumn();

if ($existingCount === 0) {
    echo "Seeding initial classroom bookings...\n";

    // 1. Pending Request by Faculty (Dr. Alan Turing, id=1, or Dr. Grace Hopper, id=2)
    // Extra Class for CSE-A
    $res1 = ClassroomBookingService::createBooking([
        'booking_title'        => 'Special Remedial Class: Distributed Systems & Microservices',
        'purpose'              => 'Additional coaching and practical architecture demonstration for students ahead of upcoming continuous assessment tests.',
        'classroom_id'         => 2, // LH-102
        'booking_date'         => date('Y-m-d', strtotime('+1 day')),
        'start_time'           => '14:30',
        'end_time'             => '16:00',
        'expected_participants'=> 45,
        'booking_type'         => 'extra_class',
        'department_id'        => 1,
        'class_id'             => 1,
        'section_id'           => 1,
        'notes'                => 'Need interactive smart board and high-speed Wi-Fi.'
    ], 2, 1);

    // 2. Seminar Request by Faculty (id=2)
    $res2 = ClassroomBookingService::createBooking([
        'booking_title'        => 'AI in Healthcare: Industry Guest Lecture & Workshop',
        'purpose'              => 'Invited talk by senior ML engineer from Apollo Hospitals on computer vision applications in medical diagnostics.',
        'classroom_id'         => 4, // SEMINAR-HALL
        'booking_date'         => date('Y-m-d', strtotime('+3 days')),
        'start_time'           => '10:00',
        'end_time'             => '12:30',
        'expected_participants'=> 120,
        'booking_type'         => 'seminar',
        'department_id'        => 1,
        'class_id'             => 1,
        'section_id'           => 1,
        'notes'                => 'Will require podium microphone and dual projector setup.'
    ], 3, 2);

    // 3. Project Presentation by Faculty (id=3)
    $res3 = ClassroomBookingService::createBooking([
        'booking_title'        => 'Capstone Project Mid-Term Evaluation Presentations',
        'purpose'              => 'Final year project teams presenting sprint milestone deliverables to evaluation committee.',
        'classroom_id'         => 1, // LH-101
        'booking_date'         => date('Y-m-d', strtotime('+2 days')),
        'start_time'           => '13:00',
        'end_time'             => '15:30',
        'expected_participants'=> 50,
        'booking_type'         => 'presentation',
        'department_id'        => 1,
        'class_id'             => 1,
        'section_id'           => 1,
        'notes'                => 'Standard projector with HDMI connection needed.'
    ], 4, 3);

    // 4. Approve booking #1 by Admin (user_id=1)
    if (!empty($res1['booking_id'])) {
        ClassroomBookingService::approveBooking((int)$res1['booking_id'], 1, 'Approved. Room LH-102 has been prepped with smart board access.');
        echo "- Approved booking #{$res1['booking_id']}\n";
    }

    // 5. Create an Approved Booking for Today so staff can test launching interactive classroom!
    $todayRes = ClassroomBookingService::createBooking([
        'booking_title'        => 'Interactive Cloud Computing Demo Session',
        'purpose'              => 'Live Docker container orchestration demonstration using slide deck and shared student interactive whiteboard.',
        'classroom_id'         => 3, // CS-LAB1
        'booking_date'         => date('Y-m-d'),
        'start_time'           => '15:00',
        'end_time'             => '17:00',
        'expected_participants'=> 40,
        'booking_type'         => 'workshop',
        'department_id'        => 1,
        'class_id'             => 1,
        'section_id'           => 1,
        'notes'                => 'Cloud lab workstations required.'
    ], 2, 1);
    if (!empty($todayRes['booking_id'])) {
        ClassroomBookingService::approveBooking((int)$todayRes['booking_id'], 1, 'Approved for Lab 1. Ready for live classroom session.');
        echo "- Created & Approved today's interactive session booking #{$todayRes['booking_id']}\n";
    }

    echo "Seeding completed successfully!\n";
} else {
    echo "Classroom bookings table already contains records ({$existingCount}). Skipping seed.\n";
}
