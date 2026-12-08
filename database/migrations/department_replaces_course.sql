-- Migration: users.department replaces users.course
--
-- Registration now asks for the student's department: the college at their
-- campus (includes/services/courses.php, get_campus_departments()). The
-- course column is no longer read or written by the app.
--
-- 1. Where a user has a course but no department, set the department to the
--    college that offers that course at the user's campus. Courses that match
--    no college at that campus (e.g. the old BSN option) leave department NULL.
-- 2. Describe the department column.
-- 3. Drop users.course.
--
-- Needs a DDL-capable account (the app account is DML only). Safe to re-run:
-- step 1 is skipped and step 3 does nothing once the column is gone.

SET @has_course := (SELECT COUNT(*) FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'course');

SET @copy := IF(@has_course > 0, "UPDATE `users` SET `department` = CASE
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Science in Agriculture major in Agricultural Economics' THEN 'College of Agriculture and Agri-Industries'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Science in Agriculture major in Agronomy' THEN 'College of Agriculture and Agri-Industries'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Science in Agriculture major in Animal Science' THEN 'College of Agriculture and Agri-Industries'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Science in Agriculture major in Crop Protection' THEN 'College of Agriculture and Agri-Industries'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Science in Agriculture major in Horticulture' THEN 'College of Agriculture and Agri-Industries'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Science in Agriculture major in Soil Science' THEN 'College of Agriculture and Agri-Industries'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Science in Food Technology' THEN 'College of Agriculture and Agri-Industries'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Science in Computer Science' THEN 'College of Computing and Information Sciences'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Science in Information System' THEN 'College of Computing and Information Sciences'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Science in Information Technology' THEN 'College of Computing and Information Sciences'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Early Childhood Education' THEN 'College of Education'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Elementary Education' THEN 'College of Education'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Secondary Education major in English' THEN 'College of Education'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Secondary Education major in Filipino' THEN 'College of Education'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Secondary Education major in Mathematics' THEN 'College of Education'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Secondary Education major in Science' THEN 'College of Education'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Science in Agricultural and Biosystems Engineering' THEN 'College of Engineering and Geosciences'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Science in Architecture' THEN 'College of Engineering and Geosciences'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Science in Civil Engineering' THEN 'College of Engineering and Geosciences'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Science in Electronics Engineering' THEN 'College of Engineering and Geosciences'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Science in Geodetic Engineering' THEN 'College of Engineering and Geosciences'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Science in Geology' THEN 'College of Engineering and Geosciences'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Science in Mechanical Engineering' THEN 'College of Engineering and Geosciences'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Science in Mining Engineering' THEN 'College of Engineering and Geosciences'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Science in Agroforestry' THEN 'College of Forestry and Environmental Sciences'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Science in Environmental Science' THEN 'College of Forestry and Environmental Sciences'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Science in Forestry' THEN 'College of Forestry and Environmental Sciences'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Arts in Sociology' THEN 'College of Humanities and Social Sciences'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Science in Psychology' THEN 'College of Humanities and Social Sciences'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Science in Social Work' THEN 'College of Humanities and Social Sciences'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Science in Applied Mathematics' THEN 'College of Mathematics and Natural Sciences'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Science in Biology major in Biodiversity Conservation' THEN 'College of Mathematics and Natural Sciences'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Science in Biology major in Medical Biology' THEN 'College of Mathematics and Natural Sciences'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Science in Biology major in Microbiology' THEN 'College of Mathematics and Natural Sciences'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Science in Biology major in Plant Biology' THEN 'College of Mathematics and Natural Sciences'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Science in Chemistry' THEN 'College of Mathematics and Natural Sciences'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Science in Marine Biology' THEN 'College of Mathematics and Natural Sciences'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Science in Mathematics' THEN 'College of Mathematics and Natural Sciences'
        WHEN `campus` = 'Main' AND `course` = 'Bachelor of Science in Physics' THEN 'College of Mathematics and Natural Sciences'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'Bachelor of Science in Accountancy' THEN 'College of Business and Accountancy'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'Bachelor of Science in Business Administration major in Financial Management' THEN 'College of Business and Accountancy'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'Bachelor of Science in Business Administration major in Human Resource Management' THEN 'College of Business and Accountancy'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'Bachelor of Science in Business Administration major in Marketing Management' THEN 'College of Business and Accountancy'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'Bachelor of Science in Entrepreneurship' THEN 'College of Business and Accountancy'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'Bachelor of Science in Management Accounting' THEN 'College of Business and Accountancy'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'Bachelor of Science in Office Administration' THEN 'College of Business and Accountancy'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'Bachelor of Science in Computer Engineering' THEN 'College of Engineering and Information Technology'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'Bachelor of Science in Electrical Engineering' THEN 'College of Engineering and Information Technology'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'Bachelor of Science in Information Technology' THEN 'College of Engineering and Information Technology'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'Bachelor of Industrial Technology major in Apparel and Fashion Technology' THEN 'College of Industrial Technology'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'Bachelor of Industrial Technology major in Architectural Drafting Technology' THEN 'College of Industrial Technology'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'Bachelor of Industrial Technology major in Automotive Technology' THEN 'College of Industrial Technology'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'Bachelor of Industrial Technology major in Construction Technology' THEN 'College of Industrial Technology'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'Bachelor of Industrial Technology major in Culinary Technology' THEN 'College of Industrial Technology'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'Bachelor of Industrial Technology major in Electrical Technology' THEN 'College of Industrial Technology'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'Bachelor of Industrial Technology major in Electronics Technology' THEN 'College of Industrial Technology'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'Bachelor of Industrial Technology major in Welding and Fabrication Technology' THEN 'College of Industrial Technology'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'Bachelor of Technical Vocational Teacher Education major in Architectural Drafting Technology' THEN 'College of Technology Education'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'Bachelor of Technical Vocational Teacher Education major in Automotive Technology' THEN 'College of Technology Education'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'Bachelor of Technical Vocational Teacher Education major in Civil and Construction Technology' THEN 'College of Technology Education'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'Bachelor of Technical Vocational Teacher Education major in Electrical Technology' THEN 'College of Technology Education'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'Bachelor of Technical Vocational Teacher Education major in Electronics Technology' THEN 'College of Technology Education'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'Bachelor of Technical Vocational Teacher Education major in Food and Service Management' THEN 'College of Technology Education'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'Bachelor of Technical Vocational Teacher Education major in Garments, Fashion and Design' THEN 'College of Technology Education'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'Bachelor of Technical Vocational Teacher Education major in Welding and Fabrication Technology' THEN 'College of Technology Education'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'Bachelor of Technology and Livelihood Education major in Home Economics' THEN 'College of Technology Education'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'Bachelor of Technology and Livelihood Education major in Industrial Arts' THEN 'College of Technology Education'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'Bachelor of Science in Hospitality Management' THEN 'College of Tourism and Hospitality Management'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'Bachelor of Science in Tourism Management' THEN 'College of Tourism and Hospitality Management'
        WHEN `campus` = 'Main' AND `course` = 'BSIT' THEN 'College of Computing and Information Sciences'
        WHEN `campus` = 'Main' AND `course` = 'BSCS' THEN 'College of Computing and Information Sciences'
        WHEN `campus` = 'Main' AND `course` = 'BSED' THEN 'College of Education'
        WHEN `campus` = 'Main' AND `course` = 'BS Biology' THEN 'College of Mathematics and Natural Sciences'
        WHEN `campus` = 'Main' AND `course` = 'BS Forestry' THEN 'College of Forestry and Environmental Sciences'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'BSIT' THEN 'College of Engineering and Information Technology'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'BSBA' THEN 'College of Business and Accountancy'
        WHEN `campus` = 'Cabadbaran' AND `course` = 'BS Industrial Technology' THEN 'College of Industrial Technology'
        ELSE `department`
    END
    WHERE `department` IS NULL AND `course` IS NOT NULL", 'DO 0');
PREPARE stmt FROM @copy; EXECUTE stmt; DEALLOCATE PREPARE stmt;

ALTER TABLE `users` MODIFY `department` VARCHAR(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL
    COMMENT 'College at the user''s campus (registration Department field); NULL if not given';

SET @drop := IF(@has_course > 0, 'ALTER TABLE `users` DROP COLUMN `course`', 'DO 0');
PREPARE stmt FROM @drop; EXECUTE stmt; DEALLOCATE PREPARE stmt;

INSERT INTO `schema_migrations` (`step_name`, `executed_at`, `status`)
SELECT 'department_replaces_course', NOW(), 'COMPLETED'
WHERE NOT EXISTS (SELECT 1 FROM `schema_migrations` WHERE `step_name` = 'department_replaces_course');
