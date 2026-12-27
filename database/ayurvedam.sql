-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 27, 2026 at 03:38 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `ayurvedam`
--

-- --------------------------------------------------------

--
-- Table structure for table `about_us`
--

CREATE TABLE `about_us` (
  `id` int(11) NOT NULL,
  `section` varchar(50) DEFAULT NULL,
  `title` varchar(100) DEFAULT NULL,
  `content` text DEFAULT NULL,
  `image` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `about_us`
--

INSERT INTO `about_us` (`id`, `section`, `title`, `content`, `image`) VALUES
(1, 'mission', 'Mission', 'To provide holistic, affordable, and accessible Ayurvedic healthcare by combining ancient wisdom with modern science.', NULL),
(2, 'vision', 'Vision', 'To be a global leader in natural healing and wellness, promoting harmony between body, mind, and spirit.', NULL),
(3, 'history', '2005', 'AyurVedam was founded with a small clinic in AyurCity.', NULL),
(4, 'history', '2012', 'Expanded to multi-specialty departments and wellness centers.', NULL),
(5, 'history', '2018', 'Partnered with national healthcare institutions.', NULL),
(6, 'history', '2023', 'Recognized as one of the top holistic healing centers in India.', NULL),
(7, 'certification', NULL, 'National Accreditation Board for Hospitals (NABH)', NULL),
(8, 'certification', NULL, 'ISO 9001:2015 Certified', NULL),
(9, 'certification', NULL, 'AYUSH Ministry Recognition', NULL),
(10, 'certification', NULL, 'Best Ayurvedic Wellness Centre Award – 2023', NULL),
(11, 'team', 'Dr. Anjali Sharma', 'Chief Ayurvedic Consultant', 'doctor1.jpg'),
(12, 'team', 'Dr. Rajiv Patel', 'Head of Panchakarma', 'doctor2.jpg'),
(13, 'team', 'Dr. Nidhi Mehta', 'Mental Wellness Specialist', 'doctor3.jpg');

-- --------------------------------------------------------

--
-- Table structure for table `admin_activity_logs`
--

CREATE TABLE `admin_activity_logs` (
  `id` int(10) UNSIGNED NOT NULL,
  `admin_id` int(10) UNSIGNED DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `details` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


-- --------------------------------------------------------

--
-- Table structure for table `admin_users`
--

CREATE TABLE `admin_users` (
  `id` int(10) UNSIGNED NOT NULL,
  `username` varchar(80) NOT NULL,
  `name` varchar(120) NOT NULL,
  `email` varchar(150) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `role` varchar(40) NOT NULL DEFAULT 'super_admin',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `last_login_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


-- --------------------------------------------------------

--
-- Table structure for table `appointments`
--

CREATE TABLE `appointments` (
  `id` int(11) NOT NULL,
  `appointment_token` varchar(50) DEFAULT NULL,
  `patient_id` varchar(100) DEFAULT NULL,
  `name` varchar(120) DEFAULT NULL,
  `email` varchar(120) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `department` varchar(100) DEFAULT NULL,
  `doctor` varchar(120) DEFAULT NULL,
  `date` date DEFAULT NULL,
  `time` time DEFAULT NULL,
  `visit_type` varchar(50) DEFAULT NULL,
  `symptoms` text DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `status` varchar(20) DEFAULT 'pending',
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `document_path` varchar(255) DEFAULT NULL,
  `document_type` varchar(100) DEFAULT NULL,
  `document_name` varchar(150) DEFAULT NULL,
  `document_id` varchar(100) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;


-- --------------------------------------------------------

--
-- Table structure for table `blog_posts`
--

CREATE TABLE `blog_posts` (
  `id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `slug` varchar(255) DEFAULT NULL,
  `content` text NOT NULL,
  `image` varchar(255) NOT NULL,
  `image_label` varchar(100) NOT NULL,
  `excerpt` text DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'published',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- Dumping data for table `blog_posts`
--

INSERT INTO `blog_posts` (`id`, `title`, `slug`, `content`, `image`, `image_label`, `excerpt`, `status`, `created_at`, `updated_at`) VALUES
(1, 'Eat Well', NULL, 'Eat well with a balanced diet to keep your body nourished and energetic.', 'eat-well.png', 'Healthy Eating', NULL, 'published', '2026-01-24 05:35:04', '2026-03-20 09:08:02'),
(2, 'Exercise Daily', NULL, 'Exercise daily to stay fit, improve stamina, and maintain overall health.', 'exercise-daily.png', 'Daily Exercise', NULL, 'published', '2026-01-24 05:35:04', '2026-03-20 09:08:02'),
(3, 'Sleep Enough', NULL, 'Sleep enough every day to help your body recover and stay mentally fresh.', 'sleep-enough.png', 'Good Sleep', NULL, 'published', '2026-01-24 05:35:04', '2026-03-20 09:08:02'),
(4, 'Keep Active', NULL, 'Keep yourself active throughout the day to boost circulation and energy.', 'keep-active.png', 'Active Lifestyle', NULL, 'published', '2026-01-24 05:35:04', '2026-03-20 09:08:02'),
(5, 'Maintain Weight', NULL, 'Maintain a healthy weight to reduce the risk of chronic diseases.', 'maintain-weight.png', 'Weight Management', NULL, 'published', '2026-01-24 05:35:04', '2026-03-20 09:08:02'),
(6, 'Stay Hydrated', NULL, 'Stay hydrated by drinking enough water for better digestion and energy.', 'stay-hydrated.png', 'Hydration', NULL, 'published', '2026-01-24 05:35:04', '2026-03-20 09:08:02');

-- --------------------------------------------------------

--
-- Table structure for table `blood_donations`
--

CREATE TABLE `blood_donations` (
  `id` int(11) NOT NULL,
  `donor_id` varchar(50) DEFAULT NULL,
  `full_name` varchar(150) DEFAULT NULL,
  `dob` date DEFAULT NULL,
  `age` int(11) DEFAULT NULL,
  `gender` varchar(20) DEFAULT NULL,
  `blood_group` varchar(10) DEFAULT NULL,
  `weight` decimal(5,2) DEFAULT NULL,
  `height` decimal(5,2) DEFAULT NULL,
  `bmi` decimal(5,2) DEFAULT NULL,
  `mobile` varchar(20) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `occupation` varchar(100) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `last_donation` varchar(50) DEFAULT NULL,
  `medication` varchar(100) DEFAULT NULL,
  `tattoo` varchar(100) DEFAULT NULL,
  `vaccination_date` varchar(50) DEFAULT NULL,
  `travel` varchar(100) DEFAULT NULL,
  `malaria` varchar(50) DEFAULT NULL,
  `jaundice` varchar(50) DEFAULT NULL,
  `hiv_risk` varchar(50) DEFAULT NULL,
  `pregnancy` varchar(50) DEFAULT NULL,
  `surgery` varchar(100) DEFAULT NULL,
  `covid` varchar(100) DEFAULT NULL,
  `hemoglobin` decimal(5,2) DEFAULT NULL,
  `blood_pressure` varchar(20) DEFAULT NULL,
  `pulse` int(11) DEFAULT NULL,
  `temperature` decimal(5,2) DEFAULT NULL,
  `donor_type` varchar(50) DEFAULT NULL,
  `donation_component` varchar(50) DEFAULT NULL,
  `preferred_date` date DEFAULT NULL,
  `preferred_time` varchar(50) DEFAULT NULL,
  `donation_center` varchar(150) DEFAULT NULL,
  `emergency_available` varchar(50) DEFAULT NULL,
  `emergency_name` varchar(150) DEFAULT NULL,
  `emergency_relation` varchar(100) DEFAULT NULL,
  `emergency_contact` varchar(20) DEFAULT NULL,
  `consent` tinyint(1) DEFAULT NULL,
  `testing_agree` tinyint(1) DEFAULT NULL,
  `signature` text DEFAULT NULL,
  `admin_status` varchar(20) NOT NULL DEFAULT 'new',
  `admin_notes` text DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `reviewed_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `certifications`
--

CREATE TABLE `certifications` (
  `id` int(11) NOT NULL,
  `title` varchar(150) NOT NULL,
  `description` text NOT NULL,
  `awarded_date` date DEFAULT NULL,
  `image` varchar(255) NOT NULL,
  `status` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- Dumping data for table `certifications`
--

INSERT INTO `certifications` (`id`, `title`, `description`, `awarded_date`, `image`, `status`, `created_at`) VALUES
(1, 'NABH Accreditation', 'National Accreditation Board for Hospitals (NABH) accreditation signifies AyurVedam’s commitment to the highest standards of patient safety, clinical excellence, ethical medical practices, quality assurance systems, and continuous improvement in healthcare delivery across all departments.', '2020-06-15', 'cert-nabh.png', 1, '2026-02-09 14:12:18'),
(2, 'ISO 9001:2015', 'ISO 9001:2015 international certification confirms that AyurVedam follows a well-defined Quality Management System, standardized operational procedures, continuous quality improvement, risk-based thinking, and consistent delivery of high-quality healthcare services.', '2019-03-10', 'cert-iso.png', 1, '2026-02-09 14:12:18'),
(3, 'Ministry of AYUSH', 'Approval from the Ministry of AYUSH, Government of India, authorizes AyurVedam to practice authentic Ayurvedic treatments, therapies, and herbal medicine formulations in compliance with national regulatory guidelines and traditional medical standards.', '2018-11-25', 'cert-ayush.png', 1, '2026-02-09 14:12:18'),
(4, 'GMP Certified Pharmacy', 'Good Manufacturing Practices (GMP) certification ensures that all herbal medicines and formulations are manufactured under strict quality control, safety protocols, hygienic environments, standardized processes, and regulatory compliance.', '2021-08-05', 'cert-gmp.png', 1, '2026-02-09 14:12:18'),
(5, 'Eco-Friendly Facility', 'Eco-Friendly Facility recognition highlights AyurVedam’s commitment to sustainable healthcare infrastructure, environmentally responsible practices, energy conservation, waste management systems, and eco-conscious hospital operations.', '2022-04-18', 'cert-eco.png', 1, '2026-02-09 14:12:18'),
(6, 'Quality Excellence Award', 'Quality Excellence Award is presented in recognition of consistent excellence in patient care, holistic treatment outcomes, service quality, patient satisfaction, professional integrity, and adherence to best healthcare practices.', '2023-12-02', 'cert-quality.png', 1, '2026-02-09 14:12:18');

-- --------------------------------------------------------

--
-- Table structure for table `departments`
--

CREATE TABLE `departments` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `icon` varchar(50) DEFAULT NULL,
  `link` varchar(100) NOT NULL,
  `type` enum('top','more') DEFAULT 'more',
  `status` tinyint(1) DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `departments`
--

INSERT INTO `departments` (`id`, `name`, `description`, `icon`, `link`, `type`, `status`, `created_at`) VALUES
(1, 'Cardiology', 'The Cardiology department provides comprehensive care for heart-related conditions, focusing on prevention, diagnosis, and long-term management of cardiovascular diseases. Our specialists combine modern medical diagnostics with lifestyle counseling, stress management, and holistic support to promote optimal heart health and improve overall quality of life.', 'icon1.png', 'cardiology', 'top', 1, '2026-02-09 23:35:39'),
(2, 'Orthopedics', 'The Orthopedics department specializes in the diagnosis and treatment of bone, joint, muscle, and spine disorders. We offer advanced care for fractures, arthritis, sports injuries, and mobility issues, supported by rehabilitation programs designed to restore strength, movement, and independence.', 'icon2.png', 'orthopedics', 'top', 1, '2026-02-09 23:35:39'),
(3, 'Neurology', 'The Neurology department focuses on disorders of the brain, spinal cord, and nervous system. Our team provides integrated neurological care for conditions such as migraines, epilepsy, stroke recovery, and nerve disorders, ensuring accurate diagnosis and long-term management.', 'icon3.png', 'neurology', 'top', 1, '2026-02-09 23:35:39'),
(4, 'Pediatrics', 'The Pediatrics department delivers specialized healthcare for infants, children, and adolescents. Our child-centered approach emphasizes preventive care, growth monitoring, immunizations, and treatment of childhood illnesses in a safe, compassionate, and friendly environment.', 'icon4.png', 'pediatrics', 'top', 1, '2026-02-09 23:35:39'),
(5, 'Ayurveda', 'The Ayurveda department offers holistic healing based on ancient Ayurvedic principles, focusing on balancing the body, mind, and spirit. Treatments include herbal medicines, personalized therapies, detox programs, and lifestyle guidance aimed at long-term wellness and disease prevention.', 'icon5.png', 'ayurveda', 'more', 1, '2026-02-09 23:35:39'),
(6, 'Panchakarma', 'The Panchakarma department provides traditional detoxification and rejuvenation therapies designed to cleanse the body at a deep level. These treatments help eliminate toxins, strengthen immunity, improve metabolism, and restore physical and mental vitality.', 'icon6.png', 'panchakarma', 'more', 1, '2026-02-09 23:35:39'),
(7, 'Naturopathy', 'The Naturopathy department promotes natural healing through nutrition therapy, hydrotherapy, yoga, and lifestyle modification. Our treatments support the body’s self-healing capacity without the use of drugs or invasive procedures.', 'icon7.png', 'naturopathy', 'more', 1, '2026-02-09 23:35:39'),
(8, 'Physiotherapy', 'The Physiotherapy department focuses on restoring movement, strength, and functional ability through personalized rehabilitation programs. Our therapies help manage pain, recover from injuries, improve posture, and enhance overall mobility.', 'icon8.png', 'physiotherapy', 'more', 1, '2026-02-09 23:35:39'),
(9, 'Mental Wellness', 'The Mental Wellness department supports emotional, psychological, and mental health through counseling, stress management, and holistic therapies. Our approach helps individuals achieve emotional balance, mental clarity, and improved quality of life.', 'icon9.png', 'mental_wellness', 'more', 1, '2026-02-09 23:35:39');

-- --------------------------------------------------------

--
-- Table structure for table `doctors`
--

CREATE TABLE `doctors` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `qualification` varchar(150) DEFAULT NULL,
  `specialty` varchar(150) DEFAULT NULL,
  `experience` varchar(50) DEFAULT NULL,
  `availability` varchar(100) DEFAULT NULL,
  `department` varchar(100) DEFAULT NULL,
  `image_path` varchar(255) DEFAULT NULL,
  `status` enum('active','inactive') DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `doctors`
--

INSERT INTO `doctors` (`id`, `name`, `qualification`, `specialty`, `experience`, `availability`, `department`, `image_path`, `status`, `created_at`) VALUES
(1, 'Dr. Priya Mehra', 'MSc. Clinical Nutrition', 'Weight Management', '8 years', 'Mon-Sat', 'Diet & Wellness', 'experts/expert1.jpg', 'active', '2026-03-14 17:00:00'),
(2, 'Dr. Neha Verma', 'BSc. Food & Nutrition', 'Diabetes Diet Planning', '5 years', 'All Days', 'Diet & Wellness', 'experts/expert2.jpg', 'active', '2026-03-14 17:00:00'),
(3, 'Dr. Rakesh Joshi', 'PhD. Nutrition Science', 'Holistic Wellness', '10 years', 'Tue-Sat', 'Diet & Wellness', 'experts/expert3.jpg', 'active', '2026-03-14 17:00:00'),
(4, 'Dr. Vinay Kapoor', 'MBBS, MD (Cardiology)', 'Cardiology Specialist', '4 years', 'Sun-Wed', 'Visiting Consultant', 'consultants/consultant1.jpg', 'active', '2026-03-14 17:00:00'),
(5, 'Dr. Sneha Rao', 'DM (Neuro), FRCP', 'Neurology Specialist', '8 years', 'Mon-Fri', 'Visiting Consultant', 'consultants/consultant2.jpg', 'active', '2026-03-14 17:00:00'),
(6, 'Dr. Arvind Mehta', 'MD (Skin), Fellowship (USA)', 'Dermatology Expert', '3 years', 'Fri-Sat', 'Visiting Consultant', 'consultants/consultant3.jpg', 'active', '2026-03-14 17:00:00'),
(7, 'Dr. Anita Verma', 'Diploma in Panchakarma', 'Abhyanga & Shirodhara Expert', '7 years', 'Tue-Fri', 'Therapist', 'therapists/therapist1.jpg', 'active', '2026-03-14 17:00:00'),
(8, 'Dr. Rahul Mehta', 'Certificate in Ayurvedic Therapies', 'Kati Basti Specialist', '5 years', 'Mon-Sat', 'Therapist', 'therapists/therapist2.jpg', 'active', '2026-03-14 17:00:00'),
(9, 'Dr. Divya Singh', 'PG Diploma in Ayurvedic Massage', 'Nasya & Vamana Therapist', '9 years', 'Tue-Sun', 'Therapist', 'therapists/therapist3.jpg', 'active', '2026-03-14 17:00:00'),
(10, 'Dr. A.K. Sinha', 'MBBS, Emergency Medicine', '24x7 Emergency Support', '15 years', 'All Days', 'Emergency', 'emergency/emergency1.jpg', 'active', '2026-03-14 17:00:00'),
(11, 'Dr. Kavita Joshi', 'BAMS, MD (Ayurveda)', 'Panchakarma Specialist', '15 years', 'Mon-Fri', 'Senior Doctor', 'seniors/senior1.jpg', 'active', '2026-03-14 17:00:00'),
(12, 'Dr. Rajeev Bansal', 'BAMS', 'Chronic Disease Management', '20 years', 'Mon-Sat', 'Senior Doctor', 'seniors/senior2.jpg', 'active', '2026-03-14 17:00:00'),
(13, 'Dr. Anjali Sharma', 'BAMS, PhD', 'Mental Wellness', '18 years', 'Tue-Thu', 'Senior Doctor', 'seniors/senior3.jpg', 'active', '2026-03-14 17:00:00'),
(14, 'Dr. Rohan Mehta', 'BAMS', 'General Ayurvedic Care', '2 years', 'Mon-Sat', 'Junior Doctor', 'juniors/junior1.jpg', 'active', '2026-03-14 17:00:00'),
(15, 'Dr. Sneha Lyer', 'BAMS', 'Diet & Lifestyle Consulting', '3 years', 'Mon-Fri', 'Junior Doctor', 'juniors/junior2.jpg', 'active', '2026-03-14 17:00:00'),
(16, 'Dr. Kunal Saxena', 'BAMS', 'Pain Management', '1.5 years', 'Tue-Sat', 'Junior Doctor', 'juniors/junior3.jpg', 'active', '2026-03-14 17:00:00'),
(17, 'Dr. Rajiv Patel', 'MBBS, Emergency Medicine', '24x7 Emergency Support', '15 years', 'All Days', 'Emergency', 'emergency/emergency2.jpg', 'active', '2026-03-14 17:00:00'),
(18, 'Dr. Rahul Sharma', 'MBBS, MD (Cardiology)', 'Cardiology Specialist', '15 years', 'Mon, Wed, Fri', 'Cardiology', 'cardiology/cardiology1.jpg', 'active', '2026-03-14 17:00:00'),
(19, 'Dr. Anuja Rao', 'DM Cardiology', 'Heart Failure Management', '10 years', 'Tue, Thu', 'Cardiology', 'cardiology/cardiology2.jpg', 'active', '2026-03-14 17:00:00'),
(20, 'Dr. Sameer Verma', 'MS Ortho', 'Joint Replacement', '12 years', 'Mon-Fri', 'Orthopedics', 'orthopedics/ortho1.jpg', 'active', '2026-03-14 17:00:00'),
(21, 'Dr. Leena Kaur', 'MBBS, MS Ortho', 'Spine & Bone Disorders', '8 years', 'Tue-Thu', 'Orthopedics', 'orthopedics/ortho2.jpg', 'active', '2026-03-14 17:00:00'),
(22, 'Dr. Ajay Nair', 'DM Neurology', 'Epilepsy & Stroke Care', '13 years', 'Mon, Wed, Sat', 'Neurology', 'neurology/neuro1.jpg', 'active', '2026-03-14 17:00:00'),
(23, 'Dr. Nidhi Shukla', 'MBBS, DM', 'Neuro Degenerative Disorders', '9 years', 'Tue-Fri', 'Neurology', 'neurology/neuro2.jpg', 'active', '2026-03-14 17:00:00'),
(24, 'Dr. Arpita Singh', 'MBBS, MD Pediatrics', 'Newborn & Child Care', '11 years', 'Mon-Fri', 'Pediatrics', 'pediatrics/pediatrics1.jpg', 'active', '2026-03-14 17:00:00'),
(25, 'Dr. Ravi Goel', 'MD Pediatrics', 'Vaccination & Growth Monitoring', '7 years', 'Tue, Thu', 'Pediatrics', 'prdiatrics/pediatrics2.jpg', 'active', '2026-03-14 17:00:00'),
(26, 'Dr. Kiran Joshi', 'BAMS', 'Ayurvedic Lifestyle Expert', '10 years', 'Mon-Fri', 'Ayurveda', 'ayurveda/ayurveda1.jpg', 'active', '2026-03-14 17:00:00'),
(27, 'Dr. Neelam Das', 'MD Ayurveda', 'Herbal Medicine Specialist', '12 years', 'Mon, Wed, Fri', 'Ayurveda', 'ayurveda/ayurveda2.jpg', 'active', '2026-03-14 17:00:00'),
(28, 'Dr. Sneha Kulkarni', 'MD Ayurveda, Panchakarma', 'Detox Therapy Expert', '9 years', 'Tue-Sat', 'Panchakarma', 'panchakarma/panchakarma1.jpg', 'active', '2026-03-14 17:00:00'),
(29, 'Dr. Harsh Jain', 'BAMS', 'Vamana & Virechana Specialist', '6 years', 'Mon, Thu', 'Panchakarma', 'panchakarma/panchakarma2.jpg', 'active', '2026-03-14 17:00:00'),
(30, 'Dr. Priya Nair', 'Diploma in Naturopathy', 'Natural Healing Expert', '8 years', 'Mon-Fri', 'Naturopathy', 'naturopathy/naturopathy1.jpg', 'active', '2026-03-14 17:00:00'),
(31, 'Dr. Vinod Patil', 'BNYS', 'Hydrotherapy & Mud Therapy', '10 years', 'Tue, Thu', 'Naturopathy', 'naturopathy/naturopathy2.jpg', 'active', '2026-03-14 17:00:00'),
(32, 'Dr. Aarti Mehta', 'BPT, MPT', 'Post-Surgery Rehab', '7 years', 'Mon-Fri', 'Physiotherapy', 'physiotherapy/physio1.jpg', 'active', '2026-03-14 17:00:00'),
(33, 'Dr. Dinesh Rao', 'MPT', 'Neuro & Ortho Rehab', '9 years', 'Tue, Sat', 'Physiotherapy', 'physiotherapy/physio2.jpg', 'active', '2026-03-14 17:00:00'),
(34, 'Dr. Ishita Verma', 'PhD Psychology', 'Stress & Anxiety Therapy', '11 years', 'Mon, Wed, Fri', 'Mental Wellness', 'mental-wellness/mental1.jpg', 'active', '2026-03-14 17:00:00'),
(35, 'Dr. Tarun Mishra', 'MPhil Clinical Psychology', 'Behavioral Counseling', '8 years', 'Tue-Thu', 'Mental Wellness', 'mental-wellness/mental2.jpg', 'active', '2026-03-14 17:00:00'),
(37, 'Rajiv Patel', 'MBBS', 'Heart Surgeon', '5', 'Mon-Sat', 'Surgery', 'uploads/doctors/doctor_69c2334fb96986.28041060.jpg', 'active', '2026-03-24 02:16:39');

-- --------------------------------------------------------

--
-- Table structure for table `donation_details`
--

CREATE TABLE `donation_details` (
  `id` int(11) NOT NULL,
  `section_title` varchar(255) DEFAULT NULL,
  `section_description` text DEFAULT NULL,
  `hero_image` varchar(255) NOT NULL,
  `organ_title` varchar(255) DEFAULT NULL,
  `organ_description` text DEFAULT NULL,
  `organ_image` varchar(255) DEFAULT NULL,
  `organ_link` varchar(255) DEFAULT NULL,
  `blood_title` varchar(255) DEFAULT NULL,
  `blood_description` text DEFAULT NULL,
  `blood_image` varchar(255) DEFAULT NULL,
  `blood_link` varchar(255) DEFAULT NULL,
  `status` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- Dumping data for table `donation_details`
--

INSERT INTO `donation_details` (`id`, `section_title`, `section_description`, `hero_image`, `organ_title`, `organ_description`, `organ_image`, `organ_link`, `blood_title`, `blood_description`, `blood_image`, `blood_link`, `status`) VALUES
(1, 'Become a Life Saver – Donate Today', 'Join AyurVedam in our mission to save lives through organ and blood donation. Your contribution can bring hope and healing to those in urgent need.', 'donation-hero.jpg', 'Organ Donation – Gift the Gift of Life', 'Organ donation helps save and improve multiple lives. Our transplant team ensures ethical practices, medical transparency, and complete donor guidance throughout the process. Register today and make a lasting impact.', 'organ_donation.png', 'donation_form', 'Blood Donation – A Drop of Hope', 'Blood donation is a safe and simple process that supports accident victims, surgical patients, and individuals undergoing critical treatments. One donation can save up to three lives.', 'blood_donation.png', 'donation_form', 1);

-- --------------------------------------------------------

--
-- Table structure for table `emergency_details`
--

CREATE TABLE `emergency_details` (
  `id` int(11) NOT NULL,
  `hero_title` varchar(255) DEFAULT NULL,
  `hero_description` text DEFAULT NULL,
  `hero_image` varchar(255) DEFAULT NULL,
  `alert_message` text DEFAULT NULL,
  `helpline_phone` varchar(50) DEFAULT NULL,
  `ambulance_phone` varchar(50) DEFAULT NULL,
  `emergency_email` varchar(100) DEFAULT NULL,
  `er_location` varchar(255) DEFAULT NULL,
  `er_hours` varchar(100) DEFAULT NULL,
  `er_description` text DEFAULT NULL,
  `feature1_icon` varchar(255) DEFAULT NULL,
  `feature1_title` varchar(255) DEFAULT NULL,
  `feature1_desc` text DEFAULT NULL,
  `feature2_icon` varchar(255) DEFAULT NULL,
  `feature2_title` varchar(255) DEFAULT NULL,
  `feature2_desc` text DEFAULT NULL,
  `feature3_icon` varchar(255) DEFAULT NULL,
  `feature3_title` varchar(255) DEFAULT NULL,
  `feature3_desc` text DEFAULT NULL,
  `er_image` varchar(255) DEFAULT NULL,
  `status` tinyint(4) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- Dumping data for table `emergency_details`
--

INSERT INTO `emergency_details` (`id`, `hero_title`, `hero_description`, `hero_image`, `alert_message`, `helpline_phone`, `ambulance_phone`, `emergency_email`, `er_location`, `er_hours`, `er_description`, `feature1_icon`, `feature1_title`, `feature1_desc`, `feature2_icon`, `feature2_title`, `feature2_desc`, `feature3_icon`, `feature3_title`, `feature3_desc`, `er_image`, `status`) VALUES
(1, '24×7 Emergency Care', 'Immediate medical response with advanced emergency facilities, trained specialists, and life-saving equipment.', 'emergency-hero.jpg', 'In case of a medical emergency, contact our 24×7 helpline immediately. Our emergency response team is always ready to assist.', '+919876543210', '+919123456780', 'emergency@ayurvedam.com', 'Ground Floor, Block A', 'Open 24/7', 'Our emergency unit is equipped with trained physicians and staff to handle all urgent care situations efficiently.', 'clock.png', '24×7 Availability', 'Round-the-clock emergency medical services.', 'ambulance.png', 'Rapid Ambulance', 'Fast response ambulance with advanced life support.', 'icu.png', 'ICU Equipped', 'Fully equipped ICU and trauma care unit.', 'emergency-room.jpg', 1);

-- --------------------------------------------------------

--
-- Table structure for table `history`
--

CREATE TABLE `history` (
  `id` int(11) NOT NULL,
  `year_title` varchar(100) NOT NULL,
  `description` text NOT NULL,
  `image` varchar(255) NOT NULL,
  `status` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- Dumping data for table `history`
--

INSERT INTO `history` (`id`, `year_title`, `description`, `image`, `status`, `created_at`) VALUES
(1, '2001 – Inception', 'AyurVedam Hospital was founded with a vision to bring authentic Ayurvedic care to the community.', '2001.png', 1, '2026-02-09 11:55:55'),
(2, '2005 – First Branch', 'Opened our first branch in the rural district, expanding access to traditional healthcare.', '2005.png', 1, '2026-02-09 11:55:55'),
(3, '2010 – 10,000+ Patients', 'Successfully treated over ten thousand patients with natural remedies and therapies.', '2010.png', 1, '2026-02-09 11:55:55'),
(4, '2015 – Panchakarma Center', 'Launched our state-of-the-art Panchakarma detox and rejuvenation center.', '2015.png', 1, '2026-02-09 11:55:55'),
(5, '2020 – NABH Accreditation', 'Received NABH accreditation for excellence in patient care and safety standards.', '2020.png', 1, '2026-02-09 11:55:55'),
(6, '2024 – Digital Expansion', 'Launched online consultation and medicine delivery services to serve patients remotely.', '2024.png', 1, '2026-02-09 11:55:55');

-- --------------------------------------------------------

--
-- Table structure for table `home_features`
--

CREATE TABLE `home_features` (
  `id` int(11) NOT NULL,
  `icon` varchar(255) DEFAULT NULL,
  `title` varchar(100) DEFAULT NULL,
  `description` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `home_features`
--

INSERT INTO `home_features` (`id`, `icon`, `title`, `description`) VALUES
(1, 'emergency.png', '24/7 Emergency', 'We are available around the clock for any urgent medical needs.'),
(2, 'doctors.png', 'Qualified Doctors', 'Our team consists of experienced and highly trained professionals.'),
(3, 'equipment.png', 'Modern Equipment', 'We use state-of-the-art technology for accurate diagnosis and treatment.'),
(4, 'affordable.png', 'Affordable Treatment', 'We offer cost-effective healthcare services without compromising quality.');

-- --------------------------------------------------------

--
-- Table structure for table `inquiries`
--

CREATE TABLE `inquiries` (
  `id` int(11) NOT NULL,
  `name` varchar(100) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `subject` varchar(150) DEFAULT NULL,
  `message` text DEFAULT NULL,
  `reply` text DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'new',
  `replied_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


-- --------------------------------------------------------

--
-- Table structure for table `login_logs`
--

CREATE TABLE `login_logs` (
  `id` int(11) NOT NULL,
  `user_type` varchar(40) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `username` varchar(120) NOT NULL,
  `ip_address` varchar(64) NOT NULL,
  `status` varchar(40) NOT NULL,
  `note` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


-- --------------------------------------------------------

--
-- Table structure for table `organ_donations`
--

CREATE TABLE `organ_donations` (
  `id` int(11) NOT NULL,
  `registration_id` varchar(50) DEFAULT NULL,
  `full_name` varchar(150) DEFAULT NULL,
  `parent_name` varchar(150) DEFAULT NULL,
  `dob` date DEFAULT NULL,
  `age` int(11) DEFAULT NULL,
  `gender` varchar(20) DEFAULT NULL,
  `marital_status` varchar(30) DEFAULT NULL,
  `nationality` varchar(50) DEFAULT NULL,
  `govt_id` varchar(100) DEFAULT NULL,
  `id_proof` varchar(255) DEFAULT NULL,
  `photo` varchar(255) DEFAULT NULL,
  `mobile` varchar(20) DEFAULT NULL,
  `alt_mobile` varchar(20) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `occupation` varchar(100) DEFAULT NULL,
  `education` varchar(100) DEFAULT NULL,
  `permanent_address` text DEFAULT NULL,
  `current_address` text DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `district` varchar(100) DEFAULT NULL,
  `state` varchar(100) DEFAULT NULL,
  `pincode` varchar(15) DEFAULT NULL,
  `country` varchar(100) DEFAULT NULL,
  `height` decimal(5,2) DEFAULT NULL,
  `weight` decimal(5,2) DEFAULT NULL,
  `bmi` decimal(5,2) DEFAULT NULL,
  `blood_group` varchar(10) DEFAULT NULL,
  `smoker` enum('Yes','No') DEFAULT NULL,
  `alcohol` enum('Yes','No') DEFAULT NULL,
  `diabetes` enum('Yes','No') DEFAULT NULL,
  `hypertension` enum('Yes','No') DEFAULT NULL,
  `cancer` enum('Yes','No') DEFAULT NULL,
  `hiv` enum('Yes','No') DEFAULT NULL,
  `hepatitis` enum('Yes','No') DEFAULT NULL,
  `tuberculosis` enum('Yes','No') DEFAULT NULL,
  `heart_disease` enum('Yes','No') DEFAULT NULL,
  `kidney_disease` enum('Yes','No') DEFAULT NULL,
  `genetic_disorder` text DEFAULT NULL,
  `infectious_disease` text DEFAULT NULL,
  `transplant_history` text DEFAULT NULL,
  `surgeries` text DEFAULT NULL,
  `medications` text DEFAULT NULL,
  `allergies` text DEFAULT NULL,
  `physician` varchar(150) DEFAULT NULL,
  `hospital` varchar(150) DEFAULT NULL,
  `organs` text DEFAULT NULL,
  `donation_type` enum('Living','After Death') DEFAULT NULL,
  `nominee_name` varchar(150) DEFAULT NULL,
  `nominee_relation` varchar(100) DEFAULT NULL,
  `nominee_contact` varchar(20) DEFAULT NULL,
  `nominee_address` text DEFAULT NULL,
  `witness1` varchar(150) DEFAULT NULL,
  `witness2` varchar(150) DEFAULT NULL,
  `consent` tinyint(1) DEFAULT NULL,
  `legal_understanding` tinyint(1) DEFAULT NULL,
  `signature` text DEFAULT NULL,
  `place` varchar(100) DEFAULT NULL,
  `ip_address` varchar(50) DEFAULT NULL,
  `admin_status` varchar(20) NOT NULL DEFAULT 'new',
  `admin_notes` text DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `reviewed_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;


-- --------------------------------------------------------

--
-- Table structure for table `patients`
--

CREATE TABLE `patients` (
  `id` int(11) NOT NULL,
  `ayur_id` varchar(20) NOT NULL,
  `name` varchar(120) NOT NULL,
  `nationality` varchar(60) NOT NULL,
  `gender` varchar(20) NOT NULL,
  `dob` date NOT NULL,
  `phone` varchar(20) NOT NULL,
  `alternate_phone` varchar(20) DEFAULT NULL,
  `email` varchar(120) NOT NULL,
  `address` text NOT NULL,
  `city` varchar(80) NOT NULL,
  `state` varchar(80) NOT NULL,
  `pincode` varchar(10) NOT NULL,
  `blood_group` varchar(10) NOT NULL,
  `marital_status` varchar(20) DEFAULT NULL,
  `occupation` varchar(120) DEFAULT NULL,
  `emergency_contact` varchar(20) NOT NULL,
  `emergency_contact_name` varchar(150) DEFAULT NULL,
  `emergency_contact_number` varchar(20) DEFAULT NULL,
  `emergency_relation` varchar(80) DEFAULT NULL,
  `identity_type` varchar(50) NOT NULL,
  `identity_number` varchar(50) NOT NULL,
  `identity_file` varchar(255) NOT NULL,
  `profile_image` varchar(255) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `approval_status` varchar(20) NOT NULL DEFAULT 'approved',
  `assigned_department` varchar(120) DEFAULT NULL,
  `assigned_doctor_id` int(10) UNSIGNED DEFAULT NULL,
  `admission_type` varchar(50) DEFAULT NULL,
  `current_symptoms` text DEFAULT NULL,
  `allergies` text DEFAULT NULL,
  `diagnosis` text DEFAULT NULL,
  `patient_status` varchar(30) NOT NULL DEFAULT 'active',
  `is_archived` tinyint(1) NOT NULL DEFAULT 0,
  `archived_at` datetime DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `registered_by` varchar(40) NOT NULL DEFAULT 'self',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;


-- --------------------------------------------------------

--
-- Table structure for table `reception_users`
--

CREATE TABLE `reception_users` (
  `id` int(11) NOT NULL,
  `username` varchar(80) NOT NULL,
  `name` varchar(120) NOT NULL,
  `email` varchar(150) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `last_login_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


-- --------------------------------------------------------

--
-- Table structure for table `reports`
--

CREATE TABLE `reports` (
  `id` int(11) NOT NULL,
  `report_id` varchar(50) NOT NULL,
  `patient_id` int(11) DEFAULT NULL,
  `patient_name` varchar(150) NOT NULL,
  `report_type` varchar(100) NOT NULL,
  `doctor_name` varchar(150) NOT NULL,
  `report_status` varchar(50) NOT NULL DEFAULT 'pending',
  `report_date` date DEFAULT NULL,
  `delivery_date` date DEFAULT NULL,
  `remarks` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;


-- --------------------------------------------------------

--
-- Table structure for table `services`
--

CREATE TABLE `services` (
  `id` int(11) NOT NULL,
  `title` varchar(100) NOT NULL,
  `description` text NOT NULL,
  `icon_class` varchar(100) NOT NULL,
  `link` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `services`
--

INSERT INTO `services` (`id`, `title`, `description`, `icon_class`, `link`) VALUES
(1, 'Ayurvedic Therapies', 'Personalized herbal treatments that promote balance and healing.', 'fas fa-spa', 'ayurveda'),
(2, 'Naturopathy', 'Natural healing techniques including hydrotherapy, mud therapy, and diet therapy.', 'fas fa-leaf', 'naturopathy'),
(3, 'Panchakarma', 'Detoxification therapies to eliminate toxins and rejuvenate the body.', 'fas fa-hand-holding-water', 'panchakarma'),
(4, 'Physiotherapy', 'Rehabilitation and pain management for musculoskeletal conditions.', 'fas fa-dumbbell', 'physiotherapy'),
(5, 'Mental Wellness', 'Stress management, meditation, and psychological counseling services.', 'fas fa-brain', 'mental_wellness'),
(6, 'In-Patient Facilities', 'Well-equipped rooms and round-the-clock care for admitted patients.', 'fas fa-user-nurse', 'in_patient'),
(7, 'Consultations', 'Expert consultations from experienced Ayurvedic and Naturopathic doctors.', 'fas fa-stethoscope', 'consultation'),
(8, 'Wellness Programs', 'Holistic programs for weight loss, diabetes, hypertension and immunity boost.', 'fas fa-heartbeat', 'wellness_programs');

-- --------------------------------------------------------

--
-- Table structure for table `site_settings`
--

CREATE TABLE `site_settings` (
  `id` int(10) UNSIGNED NOT NULL,
  `setting_key` varchar(120) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `setting_label` varchar(160) DEFAULT NULL,
  `setting_group` varchar(80) NOT NULL DEFAULT 'general',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `site_settings`
--

INSERT INTO `site_settings` (`id`, `setting_key`, `setting_value`, `setting_label`, `setting_group`, `updated_at`) VALUES
(1, 'hospital_name', 'AyurVedam', 'Hospital Name', 'branding', '2026-03-20 09:08:02'),
(2, 'hospital_email', 'support@ayurvedam.in', 'Hospital Email', 'contact', '2026-03-20 09:08:02'),
(3, 'hospital_phone', '+91-9876543210', 'Hospital Phone', 'contact', '2026-03-20 09:08:02'),
(4, 'hospital_address', 'AyurVedam Hospital, Healing Street, New Delhi', 'Hospital Address', 'contact', '2026-03-20 09:08:02'),
(5, 'emergency_phone', '+91-9876543210', 'Emergency Helpline', 'contact', '2026-03-20 09:08:02'),
(6, 'maintenance_mode', 'off', 'Maintenance Mode', 'system', '2026-03-20 09:08:02'),
(7, 'tagline', '', 'Tagline', 'branding', '2026-03-20 11:03:51'),
(8, 'support_hours', '', 'Support Hours', 'contact', '2026-03-20 11:03:51'),
(9, 'footer_about', '', 'Footer About Text', 'content', '2026-03-20 11:03:51'),
(10, 'logo_path', '', 'Logo Path', 'branding', '2026-03-20 11:03:51'),
(11, 'favicon_path', '', 'Favicon Path', 'branding', '2026-03-20 11:03:51'),
(12, 'facebook_url', '', 'Facebook URL', 'social', '2026-03-20 11:03:51'),
(13, 'instagram_url', '', 'Instagram URL', 'social', '2026-03-20 11:03:51'),
(14, 'youtube_url', '', 'YouTube URL', 'social', '2026-03-20 11:03:51');

-- --------------------------------------------------------

--
-- Table structure for table `team`
--

CREATE TABLE `team` (
  `id` int(11) NOT NULL,
  `name` varchar(150) NOT NULL,
  `designation` varchar(150) NOT NULL,
  `qualification` varchar(255) NOT NULL,
  `description` text NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `image` varchar(255) NOT NULL,
  `status` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- Dumping data for table `team`
--

INSERT INTO `team` (`id`, `name`, `designation`, `qualification`, `description`, `phone`, `email`, `image`, `status`, `created_at`, `updated_at`) VALUES
(1, 'Dr. Anjali Sharma', 'Chief Ayurvedic Consultant', 'BAMS, MD (Ayurveda)', 'Dr. Anjali Sharma has over 15 years of experience in Ayurvedic medicine. She specializes in holistic healing, chronic disease management, and personalized wellness programs based on traditional Ayurvedic principles.', '+91 98765 11111', 'anjali.sharma@ayurvedam.in', 'doctor1.jpg', 1, '2026-02-09 07:08:02', '2026-02-09 07:21:46'),
(2, 'Dr. Rajiv Patel', 'Head of Panchakarma', 'BAMS, Panchakarma Specialist', 'Dr. Rajiv Patel is an expert in Panchakarma therapies with deep knowledge of detoxification and rejuvenation treatments. He has successfully treated thousands of patients using classical Panchakarma techniques.', '+91 98765 22222', 'rajiv.patel@ayurvedam.in', 'doctor2.jpg', 1, '2026-02-09 07:08:02', '2026-02-09 07:21:46'),
(3, 'Dr. Nidhi Mehta', 'Mental Wellness Specialist', 'BAMS, PG Diploma in Mental Health', 'Dr. Nidhi Mehta focuses on mental wellness through Ayurveda, yoga, and lifestyle counseling. She works extensively with stress, anxiety, sleep disorders, and emotional well-being.', '+91 98765 33333', 'nidhi.mehta@ayurvedam.in', 'doctor3.jpg', 1, '2026-02-09 07:08:02', '2026-02-09 07:21:46'),
(4, 'Dr. Vikas Rana', 'Herbal Pharmacologist', 'BAMS, MSc Herbal Science', 'Dr. Vikas Rana has in-depth expertise in Ayurvedic herbs and formulations. He is involved in research and development of herbal medicines and ensures the highest quality of Ayurvedic preparations.', '+91 98765 44444', 'vikas.rana@ayurvedam.in', 'doctor4.jpg', 1, '2026-02-09 07:08:02', '2026-02-09 07:21:46'),
(5, 'Dr. Sneha Iyer', 'Yoga & Lifestyle Coach', 'BAMS, Certified Yoga Therapist', 'Dr. Sneha Iyer integrates yoga therapy with Ayurveda to guide patients toward healthier lifestyles. She emphasizes preventive care, posture correction, and mindful living.', '+91 98765 55555', 'sneha.iyer@ayurvedam.in', 'doctor5.jpg', 1, '2026-02-09 07:08:02', '2026-02-09 07:21:46'),
(6, 'Dr. Arjun Desai', 'Dermatology & Skin Expert', 'BAMS, Diploma in Ayurvedic Dermatology', 'Dr. Arjun Desai specializes in Ayurvedic skin treatments for acne, pigmentation, eczema, and hair disorders. His treatments focus on internal cleansing and natural skin rejuvenation.', '+91 98765 66666', 'arjun.desai@ayurvedam.in', 'doctor6.jpg', 1, '2026-02-09 07:08:02', '2026-02-09 07:21:46');

-- --------------------------------------------------------

--
-- Table structure for table `testimonials`
--

CREATE TABLE `testimonials` (
  `id` int(11) NOT NULL,
  `name` varchar(100) DEFAULT NULL,
  `title` varchar(150) DEFAULT NULL,
  `image` varchar(255) DEFAULT NULL,
  `video_url` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `testimonials`
--

INSERT INTO `testimonials` (`id`, `name`, `title`, `image`, `video_url`) VALUES
(1, 'Mr Fazl Hosany', 'Mauritian Cancer Survivor', 'patient1.jpg', 'patient1.mp4'),
(2, 'Bhavika', 'Liver Failure', 'patient2.jpg', 'patient2.mp4'),
(3, 'Mr. Devender Jeet Singh', 'Neurosurgical Treatment', 'patient3.jpg', 'patient3.mp4'),
(4, 'Rohit Saxena', 'Life-Saving Kidney Donation', 'patient4.jpg', 'patient4.mp4');

-- --------------------------------------------------------

--
-- Table structure for table `therapists`
--

CREATE TABLE `therapists` (
  `id` int(11) NOT NULL,
  `name` varchar(100) DEFAULT NULL,
  `specialization` varchar(100) DEFAULT NULL,
  `experience` varchar(50) DEFAULT NULL,
  `image` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `therapists`
--

INSERT INTO `therapists` (`id`, `name`, `specialization`, `experience`, `image`) VALUES
(1, 'Anita Verma', 'Ayurveda Therapist', '8+ Years Experience', 'therapist1.png'),
(2, 'Rahul Mehta', 'Physiotherapy Specialist', '6+ Years Experience', 'therapist2.png'),
(3, 'Divya Singh', 'Naturopathy Therapist', '5+ Years Experience', 'therapist3.png');

-- --------------------------------------------------------

--
-- Table structure for table `tokens`
--

CREATE TABLE `tokens` (
  `id` int(11) NOT NULL,
  `patient_id` int(11) NOT NULL,
  `token` varchar(20) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


-- --------------------------------------------------------

--
-- Table structure for table `treatments`
--

CREATE TABLE `treatments` (
  `id` int(11) NOT NULL,
  `department` varchar(100) DEFAULT NULL,
  `title` varchar(100) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `image_path` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `treatments`
--

INSERT INTO `treatments` (`id`, `department`, `title`, `description`, `image_path`) VALUES
(1, 'Cardiology', 'Heart Checkup', 'Heart Checkup is a comprehensive cardiovascular evaluation program designed to assess overall heart health and detect potential cardiac risks at an early stage. It includes blood pressure monitoring, lipid profile testing, ECG analysis, stress testing, and detailed physician consultation. The program focuses on preventive cardiology, lifestyle modification guidance, and risk assessment to ensure long-term heart wellness and early detection of cardiovascular diseases.', 'heart-checkup.jpg'),
(2, 'Cardiology', 'EKG / ECG Diagnosis', 'EKG / ECG Diagnosis is a specialized diagnostic service that records the electrical activity of the heart to identify irregular heart rhythms, blockages, ischemia, and other cardiac abnormalities. This non-invasive test plays a critical role in early detection of arrhythmias, heart attacks, and structural heart issues, enabling timely medical intervention and accurate treatment planning.', 'ecg.jpg'),
(3, 'Cardiology', 'Cardiac Rehabilitation', 'Cardiac Rehabilitation is a medically supervised recovery program designed for patients recovering from heart surgery, heart attack, or other cardiac conditions. It includes structured exercise therapy, dietary counseling, risk factor management, stress reduction techniques, and continuous monitoring to improve cardiovascular strength, prevent recurrence, and enhance overall quality of life.', 'cardiac-rehab.jpg'),
(4, 'Orthopedics', 'Joint Pain Therapy', 'Joint Pain Therapy focuses on relieving pain and inflammation in joints such as knees, hips, shoulders, and elbows. The treatment includes physiotherapy, medication management, mobility exercises, and advanced non-surgical interventions to restore flexibility, reduce stiffness, and improve functional movement for long-term joint health.', 'joint-pain.jpg'),
(5, 'Orthopedics', 'Bone Fracture Rehab', 'Bone Fracture Rehabilitation is a structured recovery program aimed at restoring strength, mobility, and function after bone fractures or orthopedic injuries. It involves guided physical therapy, muscle strengthening exercises, mobility training, and pain management strategies to ensure safe and complete recovery.', 'fracture-rehab.jpg'),
(6, 'Orthopedics', 'Spine Alignment Therapy', 'Spine Alignment Therapy is designed to correct posture-related issues, spinal misalignment, and chronic back pain. The program includes manual therapy, corrective exercises, posture education, and pain management techniques to improve spinal stability, flexibility, and overall musculoskeletal health.', 'spine-therapy.jpg'),
(7, 'Neurology', 'Stroke Rehabilitation', 'Stroke Rehabilitation provides specialized care for patients recovering from stroke, focusing on regaining motor skills, speech, cognitive abilities, and independence. The multidisciplinary program includes physiotherapy, occupational therapy, speech therapy, and neurological monitoring to maximize functional recovery.', 'neurology-stroke.jpg'),
(8, 'Neurology', 'Epilepsy Management', 'Epilepsy Management offers comprehensive treatment plans for controlling seizures and improving neurological stability. It includes diagnostic evaluation, medication therapy, lifestyle guidance, and continuous neurological monitoring to reduce seizure frequency and enhance patient safety.', 'neurology-epilepsy.jpg'),
(9, 'Neurology', 'Neuropathy Therapy', 'Neuropathy Therapy focuses on treating peripheral nerve disorders that cause pain, numbness, tingling, and weakness. Treatment may include medication, nerve stimulation therapy, physiotherapy, and metabolic management to improve nerve function and quality of life.', 'neurology-neuropathy.jpg'),
(10, 'Pediatrics', 'Newborn Care', 'Newborn Care provides specialized medical attention for infants immediately after birth, ensuring healthy growth and development. Services include neonatal assessment, feeding guidance, vaccination planning, infection prevention, and monitoring of vital parameters to ensure safe early life care.', 'pediatrics-newborn.jpg'),
(11, 'Pediatrics', 'Childhood Vaccination', 'Childhood Vaccination ensures protection against common and serious childhood diseases through scheduled immunization programs. The service includes vaccine administration, growth monitoring, parental counseling, and adherence to national immunization guidelines for comprehensive child health protection.', 'pediatrics-vaccination.jpg'),
(12, 'Pediatrics', 'Growth & Development Monitoring', 'Growth & Development Monitoring involves regular pediatric assessments to track physical growth, cognitive development, nutritional status, and behavioral milestones. Early identification of developmental delays allows timely intervention and supportive care for optimal child development.', 'pediatrics-growth.jpg'),
(13, 'Ayurveda', 'Shirodhara', 'Shirodhara is a traditional Ayurvedic therapy in which warm, medicated herbal oil or decoction is poured continuously in a steady stream over the forehead, particularly on the third-eye region. This deeply relaxing therapy helps calm the nervous system, reduce stress, improve sleep quality, relieve anxiety, and balance mental and emotional health. It is commonly recommended for insomnia, hypertension, migraine, and psychosomatic disorders.', 'shirodhara.jpg'),
(14, 'Ayurveda', 'Abhyanga', 'Abhyanga is a full-body therapeutic massage performed using warm herbal oils selected according to an individual’s body constitution (Dosha). The therapy improves blood circulation, nourishes tissues, enhances lymphatic drainage, reduces muscle stiffness, promotes detoxification, and strengthens the immune system. Regular Abhyanga supports overall vitality and relaxation.', 'abhyanga.jpg'),
(15, 'Ayurveda', 'Panchakarma', 'Panchakarma is a comprehensive Ayurvedic detoxification and rejuvenation program consisting of five purification procedures including Vamana, Virechana, Basti, Nasya, and Raktamokshana. It is designed to eliminate accumulated toxins (Ama), restore dosha balance, enhance digestion, improve metabolism, and promote long-term wellness under expert medical supervision.', 'panchakarma.jpg'),
(16, 'Ayurveda', 'Herbal Steam Bath', 'Herbal Steam Bath is a natural therapeutic procedure in which the body is exposed to steam infused with medicinal herbs. The therapy helps open skin pores, remove toxins through sweating, relieve muscle tension, improve circulation, and enhance respiratory function while promoting relaxation and detoxification.', 'herbalsteam.jpg'),
(17, 'Ayurveda', 'Kati Basti', 'Kati Basti is a specialized Ayurvedic treatment for lower back pain in which warm medicated oil is retained over the lumbar region within a dough ring structure. This therapy nourishes spinal tissues, reduces inflammation, strengthens muscles, and provides significant relief from chronic back pain, sciatica, and spinal stiffness.', 'kati-basti.jpg'),
(18, 'Panchakarma', 'Vamana (Emesis Therapy)', 'Vamana is a therapeutic emesis procedure used in Panchakarma to eliminate excess Kapha toxins from the body through controlled vomiting. It is recommended for respiratory disorders, chronic allergies, asthma, and metabolic imbalances. The therapy is performed under strict medical supervision to ensure safe detoxification and dosha balance.', 'vamana.jpg'),
(19, 'Panchakarma', 'Virechana (Purgation Therapy)', 'Virechana is a controlled purgation therapy aimed at eliminating excess Pitta toxins from the gastrointestinal tract. It supports liver detoxification, improves digestion, clears skin disorders, and balances metabolic functions. The therapy enhances internal cleansing and promotes systemic rejuvenation.', 'virechana.jpg'),
(20, 'Panchakarma', 'Basti (Medicated Enema)', 'Basti is a medicated enema therapy considered one of the most effective Ayurvedic treatments for balancing Vata dosha. Herbal decoctions or oils are administered rectally to detoxify the colon, improve digestion, relieve constipation, strengthen immunity, and treat neurological and musculoskeletal disorders.', 'basti.jpg'),
(21, 'Panchakarma', 'Nasya (Nasal Therapy)', 'Nasya therapy involves the administration of medicated herbal oils or powders through the nasal passages to cleanse and strengthen the head and neck region. It is beneficial for sinusitis, migraine, nasal congestion, respiratory disorders, and improving mental clarity and sensory functions.', 'nasya.jpg'),
(22, 'Panchakarma', 'Raktamokshana (Bloodletting)', 'Raktamokshana is a traditional blood purification therapy aimed at removing impure blood and toxins from the body. It is recommended for certain skin disorders, inflammatory conditions, and chronic infections. The procedure helps improve circulation and restore systemic balance.', 'raktamokshana.jpg'),
(23, 'Naturopathy', 'Hydrotherapy', 'Hydrotherapy utilizes water at varying temperatures and pressures to stimulate circulation, relieve pain, reduce inflammation, and promote relaxation. It includes techniques such as contrast baths, water immersion therapy, and therapeutic showers to enhance physical recovery and detoxification.', 'hydrotherapy.jpg'),
(24, 'Naturopathy', 'Mud Therapy', 'Mud Therapy involves the application of natural medicinal mud to specific areas or the entire body to absorb toxins, improve skin health, reduce inflammation, and stimulate circulation. It is widely used for dermatological conditions, joint pain, and detoxification programs.', 'mudtherapy.jpg'),
(25, 'Naturopathy', 'Yoga & Meditation', 'Yoga & Meditation is a holistic wellness practice combining physical postures, breathing techniques, and mindfulness meditation to improve flexibility, strength, immunity, and mental clarity. Regular practice reduces stress, enhances emotional stability, promotes relaxation, and supports overall mind-body harmony.', 'yoga.jpg'),
(26, 'Physiotherapy', 'Back Pain Management', 'Back Pain Management is a comprehensive physiotherapy program designed to diagnose, treat, and prevent acute and chronic back pain conditions. It includes posture correction, spinal mobilization, strengthening exercises, core stability training, ergonomic guidance, and pain relief techniques. The program aims to reduce inflammation, improve spinal alignment, enhance flexibility, and restore functional mobility for long-term relief and prevention of recurring back problems.', 'pt-backpain.jpg'),
(27, 'Physiotherapy', 'Knee Rehabilitation', 'Knee Rehabilitation is a structured recovery program tailored for patients suffering from ligament injuries, arthritis, meniscus tears, fractures, or post-surgical conditions such as ACL reconstruction and knee replacement. It focuses on muscle strengthening, range-of-motion exercises, balance training, gait correction, and progressive functional therapy to restore joint stability, improve mobility, and ensure safe return to daily activities or sports.', 'pt-knee.jpg'),
(28, 'Physiotherapy', 'Paralysis Recovery', 'Paralysis Recovery is an advanced neuro-rehabilitation program aimed at improving motor function and independence in patients affected by stroke, spinal cord injury, or neurological disorders. The treatment plan includes physiotherapy, occupational therapy, neuromuscular stimulation, coordination training, and functional movement exercises to enhance nerve regeneration, muscle control, and overall quality of life.', 'pt-paralysis.jpg'),
(29, 'Physiotherapy', 'Sports Injury Care', 'Sports Injury Care provides specialized assessment and rehabilitation for muscle strains, ligament tears, tendon injuries, joint dislocations, and overuse conditions. The program incorporates manual therapy, therapeutic exercises, injury prevention strategies, performance conditioning, and recovery protocols to ensure safe healing and optimized athletic performance.', 'pt-sports.jpg'),
(30, 'Mental Wellness', 'Guided Meditation', 'Guided Meditation is a professionally supervised mental wellness practice designed to reduce stress, calm the mind, and enhance emotional balance. Through structured breathing techniques, visualization methods, and mindfulness exercises, this program helps manage anxiety, improve sleep quality, increase concentration, and promote long-term psychological resilience.', 'mental-meditation.jpg'),
(31, 'Mental Wellness', 'Psychological Counseling', 'Psychological Counseling provides confidential and evidence-based therapeutic support for individuals experiencing stress, anxiety, depression, relationship challenges, and emotional difficulties. Certified mental health professionals use structured counseling approaches such as cognitive behavioral therapy and emotional coping strategies to strengthen mental resilience and promote long-term well-being.', 'mental-counseling.jpg'),
(32, 'Mental Wellness', 'Mindful Yoga', 'Mindful Yoga integrates gentle physical postures, controlled breathing exercises, and mindfulness meditation techniques to improve physical flexibility, emotional stability, and mental clarity. This holistic practice supports stress reduction, enhances body awareness, strengthens muscles, improves posture, and promotes overall mind-body harmony in a safe and supportive environment.', 'mental-yoga.jpg');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `about_us`
--
ALTER TABLE `about_us`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `admin_activity_logs`
--
ALTER TABLE `admin_activity_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_activity_admin` (`admin_id`),
  ADD KEY `idx_activity_action` (`action`),
  ADD KEY `idx_activity_created` (`created_at`);

--
-- Indexes for table `admin_users`
--
ALTER TABLE `admin_users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_admin_username` (`username`),
  ADD UNIQUE KEY `uniq_admin_email` (`email`);

--
-- Indexes for table `appointments`
--
ALTER TABLE `appointments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `appointment_token` (`appointment_token`);

--
-- Indexes for table `blog_posts`
--
ALTER TABLE `blog_posts`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `blood_donations`
--
ALTER TABLE `blood_donations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `donor_id` (`donor_id`),
  ADD KEY `idx_blood_mobile` (`mobile`),
  ADD KEY `idx_donor_id` (`donor_id`);

--
-- Indexes for table `certifications`
--
ALTER TABLE `certifications`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `departments`
--
ALTER TABLE `departments`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `doctors`
--
ALTER TABLE `doctors`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `donation_details`
--
ALTER TABLE `donation_details`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `emergency_details`
--
ALTER TABLE `emergency_details`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `history`
--
ALTER TABLE `history`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `home_features`
--
ALTER TABLE `home_features`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `inquiries`
--
ALTER TABLE `inquiries`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `login_logs`
--
ALTER TABLE `login_logs`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `organ_donations`
--
ALTER TABLE `organ_donations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `registration_id` (`registration_id`),
  ADD KEY `idx_organ_mobile` (`mobile`),
  ADD KEY `idx_registration_id` (`registration_id`);

--
-- Indexes for table `patients`
--
ALTER TABLE `patients`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `ayur_id` (`ayur_id`),
  ADD UNIQUE KEY `phone` (`phone`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `reception_users`
--
ALTER TABLE `reception_users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indexes for table `reports`
--
ALTER TABLE `reports`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `report_id` (`report_id`),
  ADD KEY `idx_report_status` (`report_status`),
  ADD KEY `idx_created_at` (`created_at`),
  ADD KEY `idx_patient_name` (`patient_name`),
  ADD KEY `idx_report_type` (`report_type`),
  ADD KEY `idx_doctor_name` (`doctor_name`),
  ADD KEY `idx_patient_id` (`patient_id`),
  ADD KEY `idx_report_date` (`report_date`),
  ADD KEY `idx_delivery_date` (`delivery_date`);

--
-- Indexes for table `services`
--
ALTER TABLE `services`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `site_settings`
--
ALTER TABLE `site_settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_site_settings_key` (`setting_key`);

--
-- Indexes for table `team`
--
ALTER TABLE `team`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `testimonials`
--
ALTER TABLE `testimonials`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `therapists`
--
ALTER TABLE `therapists`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `tokens`
--
ALTER TABLE `tokens`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `token` (`token`),
  ADD KEY `patient_id` (`patient_id`);

--
-- Indexes for table `treatments`
--
ALTER TABLE `treatments`
  ADD PRIMARY KEY (`id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `about_us`
--
ALTER TABLE `about_us`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `admin_activity_logs`
--
ALTER TABLE `admin_activity_logs`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `admin_users`
--
ALTER TABLE `admin_users`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=21;

--
-- AUTO_INCREMENT for table `appointments`
--
ALTER TABLE `appointments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- AUTO_INCREMENT for table `blog_posts`
--
ALTER TABLE `blog_posts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `blood_donations`
--
ALTER TABLE `blood_donations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `certifications`
--
ALTER TABLE `certifications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `departments`
--
ALTER TABLE `departments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `doctors`
--
ALTER TABLE `doctors`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=38;

--
-- AUTO_INCREMENT for table `donation_details`
--
ALTER TABLE `donation_details`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `emergency_details`
--
ALTER TABLE `emergency_details`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `history`
--
ALTER TABLE `history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `home_features`
--
ALTER TABLE `home_features`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `inquiries`
--
ALTER TABLE `inquiries`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `login_logs`
--
ALTER TABLE `login_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=151;

--
-- AUTO_INCREMENT for table `organ_donations`
--
ALTER TABLE `organ_donations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `patients`
--
ALTER TABLE `patients`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=26;

--
-- AUTO_INCREMENT for table `reception_users`
--
ALTER TABLE `reception_users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `reports`
--
ALTER TABLE `reports`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT for table `services`
--
ALTER TABLE `services`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `site_settings`
--
ALTER TABLE `site_settings`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT for table `team`
--
ALTER TABLE `team`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `testimonials`
--
ALTER TABLE `testimonials`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `therapists`
--
ALTER TABLE `therapists`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `tokens`
--
ALTER TABLE `tokens`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `treatments`
--
ALTER TABLE `treatments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=292628;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
