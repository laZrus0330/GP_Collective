<?php
/**
 * includes/services/courses.php
 * ─────────────────────────────────────────────────────────────────────────────
 * Undergraduate programs per campus, for the Course / Program dropdown at
 * registration. The list shown depends on the student's campus, and the
 * server only accepts a course offered at that campus.
 *
 * Sources (checked December 2026):
 *   Main (Ampayon):  each college's "Available Programs" on carsu.edu.ph/ovpaa/
 *                    and the accreditation list at carsu.edu.ph/?p=7009
 *   Cabadbaran:      csucc.edu.ph/programs-offered/ and its college pages
 * Programs marked "to be offered", diplomas and graduate programs are left out.
 */
declare(strict_types=1);

/** @return array<string, array<string, string[]>> campus => college => programs */
function get_campus_courses(): array
{
    return [
        'Main' => [
            'College of Agriculture and Agri-Industries' => [
                'Bachelor of Science in Agriculture',
                'Bachelor of Agricultural Technology',
            ],
            'College of Computing and Information Sciences' => [
                'Bachelor of Science in Computer Science',
                'Bachelor of Science in Information Systems',
                'Bachelor of Science in Information Technology',
            ],
            'College of Education' => [
                'Bachelor of Elementary Education',
                'Bachelor of Secondary Education',
            ],
            'College of Engineering and Geosciences' => [
                'Bachelor of Science in Agricultural and Biosystems Engineering',
                'Bachelor of Science in Civil Engineering',
                'Bachelor of Science in Electronics Engineering',
                'Bachelor of Science in Geodetic Engineering',
                'Bachelor of Science in Geology',
                'Bachelor of Science in Mining Engineering',
            ],
            'College of Forestry and Environmental Sciences' => [
                'Bachelor of Science in Agroforestry',
                'Bachelor of Science in Environmental Science',
                'Bachelor of Science in Forestry',
            ],
            'College of Humanities and Social Sciences' => [
                'Bachelor of Arts in Sociology',
                'Bachelor of Science in Psychology',
                'Bachelor of Science in Social Work',
            ],
            'College of Mathematics and Natural Sciences' => [
                'Bachelor of Science in Applied Mathematics',
                'Bachelor of Science in Biology',
                'Bachelor of Science in Chemistry',
                'Bachelor of Science in Marine Biology',
                'Bachelor of Science in Mathematics',
                'Bachelor of Science in Physics',
            ],
        ],
        'Cabadbaran' => [
            'College of Business and Accountancy' => [
                'Bachelor of Science in Accountancy',
                'Bachelor of Science in Business Administration',
                'Bachelor of Science in Entrepreneurship',
                'Bachelor of Science in Management Accounting',
                'Bachelor of Science in Office Administration',
            ],
            'College of Engineering and Information Technology' => [
                'Bachelor of Science in Computer Engineering',
                'Bachelor of Science in Electrical Engineering',
                'Bachelor of Science in Information Technology',
            ],
            'College of Industrial Technology' => [
                'Bachelor of Science in Industrial Technology major in Apparel and Fashion Technology',
                'Bachelor of Science in Industrial Technology major in Architectural Drafting Technology',
                'Bachelor of Science in Industrial Technology major in Automotive Technology',
                'Bachelor of Science in Industrial Technology major in Civil and Construction Technology',
                'Bachelor of Science in Industrial Technology major in Culinary Technology',
                'Bachelor of Science in Industrial Technology major in Electrical Technology',
                'Bachelor of Science in Industrial Technology major in Electronics Technology',
                'Bachelor of Science in Industrial Technology major in Welding and Fabrication Technology',
            ],
            'College of Technology Education' => [
                'Bachelor of Technical-Vocational Teacher Education major in Automotive Technology',
                'Bachelor of Technical-Vocational Teacher Education major in Electronics Technology',
                'Bachelor of Technical-Vocational Teacher Education major in Food and Service Management',
                'Bachelor of Technical-Vocational Teacher Education major in Garments, Fashion and Design',
                'Bachelor of Technology and Livelihood Education major in Home Economics',
                'Bachelor of Technology and Livelihood Education major in Industrial Arts',
            ],
            'College of Tourism and Hospitality Management' => [
                'Bachelor of Science in Food and Beverage Service Management',
                'Bachelor of Science in Hospitality Management',
                'Bachelor of Science in Tourism Management',
            ],
        ],
    ];
}

/** Is $course offered at $campus? (empty course = not chosen, allowed) */
function is_campus_course(string $campus, string $course): bool
{
    foreach (get_campus_courses()[$campus] ?? [] as $programs) {
        if (in_array($course, $programs, true)) {
            return true;
        }
    }
    return false;
}
