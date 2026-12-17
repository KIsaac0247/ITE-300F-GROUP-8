<?php
declare(strict_types=1);

function getHostelRulesAndTerms(): array
{
    return [
        'regulations' => [
            'Non-Refundable Fee & Misconduct Expulsion Policy: All accommodation fees paid into either a University Hall or a Private Affiliated Hostel are strictly non-refundable upon voluntary exit, and a paid bed space remains reserved for the student until the end of the academic year. However, any resident found guilty of serious misconduct or breach of regulations will be sacked (dismissed) immediately and blacklisted from all USTED-managed halls and affiliated hostels.',
            'University Halls vs. Private Affiliated Hostels Dismissal Rule: In University-Owned Halls, dismissal for misconduct carries zero refund under any circumstance. In Private Affiliated Hostels only, if a Hostel Manager dismisses (sacks) a resident and submits a formal written dismissal & refund request letter to the University, the Administration may compute a pro-rata refund based strictly on the remaining unspent months of the academic year (less any damage or utility deductions).',
            'Single-Sex Room Occupancy Rule: A hall or hostel may be designated as Mixed or Single-Sex. In Mixed facilities, male rooms and female rooms may sit opposite or adjacent to each other and may share common corridor washrooms or kitchens, provided every individual room (whether 1-in-a-room, 2-in-a-room, or more) is occupied strictly by one sex (all-male or all-female).',
            'Room Facility Tiers & Shared Spaces: Students must select rooms matching their preferred facility package (Self-Contained Executive with Fridge/TV/Toilet & Bath/Private Porch, Self-Contained Plus with Toilet & Bath/Porch, En-Suite with Toilet & Bath only, or Standard Room sharing washroom and kitchen/porch) and respect shared corridor facilities.',
            'Single Bed Quota & Academic Year Billing: Each student is entitled to one (1) active bed space covering the full academic year (Semesters 1 & 2). Sub-letting, selling, or transferring a room slot to another person is strictly prohibited and leads to immediate dismissal and blacklisting.',
            '24-Hour Deposit Hold Rule: A reserved space is held for exactly 24 hours. Unpaid reservations expire automatically and return to the public room pool.',
            'Mandatory Porter Check-In: No student may occupy a room without presenting a verified Paystack Clearance Slip to the school-appointed Hostel Porter at the lodge for official Checked_In verification.',
            'Quiet Hours & Visitation: Quiet study hours run from 10:00 PM to 6:00 AM daily. Visitors are permitted only between 8:00 AM and 8:00 PM and must sign the Porter Lodge register.',
            'Electrical & Fire Safety: High-wattage cooking appliances (electric stoves, immersion heaters, gas cylinders) are banned inside bedrooms; cooking is permitted only on private porches or designated shared kitchen spaces.',
        ],
        'dos' => [
            'Read all hostel terms, non-refundable fee rules, and misconduct dismissal policies carefully before creating an account or reserving a room.',
            'Check your selected room capacity and facility package (Fridge, TV, Toilet & Bath, Porch, or Shared Kitchen) before paying.',
            'Complete your Paystack deposit within 24 hours of placing a hold and print or save your Clearance Slip.',
            'Keep shared corridor washrooms, kitchens, and porches clean and report any faulty sockets or plumbing via the Maintenance Issues portal.',
            'Cooperate with school-appointed Hostel Porters and Private Hostel Managers during check-in verification and routine inspections.',
        ],
        'donts' => [
            'Do NOT engage in any form of bad misconduct, fighting, theft, vandalism, or rule violations—you will be sacked immediately, blacklisted, and forfeit your University Hall fee.',
            'Do NOT share a bedroom with a member of the opposite sex; all multi-occupant rooms are strictly single-sex.',
            'Do NOT cook inside enclosed bedrooms—use only your private porch or designated shared kitchen area.',
            'Do NOT share your portal password, booking reference code, or clearance slip with unauthorized persons.',
            'Do NOT squat unregistered guests overnight or sub-let your bed space to another student.',
            'Do NOT tamper with room appliances (fridge, TV, fan), electrical boards, or plumbing fixtures.',
        ],
    ];
}
