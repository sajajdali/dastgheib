-- MariaDB dump 10.19  Distrib 10.4.28-MariaDB, for osx10.10 (x86_64)
--
-- Host: 127.0.0.1    Database: tenant_demo_local
-- ------------------------------------------------------
-- Server version	10.4.28-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `roles`
--

DROP TABLE IF EXISTS `roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `roles` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `guard_name` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `roles_name_guard_name_unique` (`name`,`guard_name`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `roles`
--

LOCK TABLES `roles` WRITE;
/*!40000 ALTER TABLE `roles` DISABLE KEYS */;
INSERT INTO `roles` VALUES (1,'پرسنل مجموعه','web','2026-10-05 10:37:34','2026-10-05 10:37:34'),(2,'مدیر سیستم','web','2026-10-05 10:37:34','2026-10-05 10:37:34'),(3,'مدیر مجموعه','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(4,'پذیرش','web','2026-10-05 10:37:58','2026-10-05 10:37:58'),(5,'پزشک','web','2026-10-05 10:37:58','2026-10-05 10:37:58'),(6,'مشاور','web','2026-10-05 10:37:58','2026-10-05 10:37:58'),(7,'حسابدار','web','2026-10-05 10:37:58','2026-10-05 10:37:58'),(8,'انباردار','web','2026-10-05 10:37:58','2026-10-05 10:37:58');
/*!40000 ALTER TABLE `roles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `permissions`
--

DROP TABLE IF EXISTS `permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `permissions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `guard_name` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `permissions_name_guard_name_unique` (`name`,`guard_name`)
) ENGINE=InnoDB AUTO_INCREMENT=79 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `permissions`
--

LOCK TABLES `permissions` WRITE;
/*!40000 ALTER TABLE `permissions` DISABLE KEYS */;
INSERT INTO `permissions` VALUES (1,'photos.view','web','2026-10-05 10:37:15','2026-10-05 10:37:15'),(2,'followups.campaign_cost','web','2026-10-05 10:37:19','2026-10-05 10:37:19'),(3,'tickets.delete','web','2026-10-05 10:37:19','2026-10-05 10:37:19'),(4,'attendance.clock','web','2026-10-05 10:37:27','2026-10-05 10:37:27'),(5,'patients.view_phone','web','2026-10-05 10:37:27','2026-10-05 10:37:27'),(6,'activity_logs.view','web','2026-10-05 10:37:27','2026-10-05 10:37:27'),(7,'patients.hide_phone','web','2026-10-05 10:37:36','2026-10-05 10:37:36'),(8,'patients.view','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(9,'patients.create','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(10,'patients.update','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(11,'patients.delete','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(12,'patients.wallet','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(13,'appointments.view','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(14,'appointments.create','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(15,'appointments.update','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(16,'appointments.delete','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(17,'appointments.income','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(18,'appointments.sms','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(19,'followups.view','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(20,'followups.create','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(21,'followups.update','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(22,'followups.campaigns','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(23,'reports.view','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(24,'reports.financial','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(25,'reports.appointments','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(26,'reports.marketing','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(27,'reports.staff','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(28,'reports.doctors','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(29,'reports.debtors','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(30,'inventory.view','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(31,'inventory.create','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(32,'inventory.update','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(33,'inventory.delete','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(34,'inventory.cost','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(35,'beauty.view','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(36,'beauty.manage','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(37,'resources.view','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(38,'resources.doctors','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(39,'resources.staff','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(40,'resources.channels','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(41,'tickets.view','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(42,'tickets.create','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(43,'tickets.update','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(44,'tickets.close','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(45,'services.view','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(46,'services.manage','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(47,'bills.view','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(48,'bills.manage','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(49,'attendance.view','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(50,'attendance.manage','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(51,'payroll.view','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(52,'settings.view','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(53,'settings.manage','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(54,'settings.users','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(55,'roles.view','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(56,'roles.manage','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(57,'roles.assign','web','2026-10-05 10:37:57','2026-10-05 10:37:57'),(58,'personal_report.view','web','2026-10-19 08:29:20','2026-10-19 08:29:20'),(59,'assistant.use','web','2026-10-31 04:28:14','2026-10-31 04:28:14'),(60,'assistant.manage','web','2026-10-31 04:28:14','2026-10-31 04:28:14'),(61,'assistant.usage.view','web','2026-11-02 11:22:01','2026-11-02 11:22:01'),(62,'appointments.past_view','web','2026-11-15 08:19:57','2026-11-15 08:19:57'),(63,'appointments.past_update','web','2026-11-15 08:19:57','2026-11-15 08:19:57'),(64,'appointments.finalized_services_update','web','2026-11-15 08:19:57','2026-11-15 08:19:57'),(65,'personal_report.details','web','2026-11-16 16:51:38','2026-11-16 16:51:38'),(66,'employee_portal.leave_request','web','2026-11-16 16:51:38','2026-11-16 16:51:38'),(67,'employee_portal.advance_request','web','2026-11-16 16:51:38','2026-11-16 16:51:38'),(68,'employee_portal.message','web','2026-11-16 16:51:38','2026-11-16 16:51:38'),(69,'employee_portal.manage','web','2026-11-16 16:51:38','2026-11-16 16:51:38'),(70,'employee_portal.templates_manage','web','2026-11-16 16:51:38','2026-11-16 16:51:38'),(71,'employee_portal.adjustments_manage','web','2026-11-16 16:51:38','2026-11-16 16:51:38'),(72,'group_chat.view','web','2026-11-16 16:51:39','2026-11-16 16:51:39'),(73,'group_chat.send','web','2026-11-16 16:51:39','2026-11-16 16:51:39'),(74,'group_chat.edit','web','2026-11-16 16:51:39','2026-11-16 16:51:39'),(75,'group_chat.delete','web','2026-11-16 16:51:39','2026-11-16 16:51:39'),(76,'group_chat.moderate','web','2026-11-16 16:51:39','2026-11-16 16:51:39'),(77,'staff_tasks.view','web','2026-11-24 09:51:53','2026-11-24 09:51:53'),(78,'staff_tasks.manage','web','2026-11-24 09:51:53','2026-11-24 09:51:53');
/*!40000 ALTER TABLE `permissions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `role_has_permissions`
--

DROP TABLE IF EXISTS `role_has_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `role_has_permissions` (
  `permission_id` bigint(20) unsigned NOT NULL,
  `role_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`permission_id`,`role_id`),
  KEY `role_has_permissions_role_id_foreign` (`role_id`),
  CONSTRAINT `role_has_permissions_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `role_has_permissions_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `role_has_permissions`
--

LOCK TABLES `role_has_permissions` WRITE;
/*!40000 ALTER TABLE `role_has_permissions` DISABLE KEYS */;
INSERT INTO `role_has_permissions` VALUES (1,1),(1,2),(1,3),(2,2),(2,3),(2,6),(3,2),(3,3),(4,1),(4,2),(4,3),(5,1),(5,2),(5,3),(5,4),(5,6),(6,1),(6,2),(6,3),(8,1),(8,2),(8,3),(8,4),(8,5),(8,6),(9,2),(9,3),(9,4),(10,2),(10,3),(10,4),(10,5),(11,2),(11,3),(11,4),(12,2),(12,3),(12,4),(13,1),(13,2),(13,3),(13,4),(13,5),(13,6),(14,2),(14,3),(14,4),(15,2),(15,3),(15,4),(15,5),(15,6),(16,2),(16,3),(16,4),(17,2),(17,3),(17,4),(17,7),(18,2),(18,3),(18,4),(19,1),(19,2),(19,3),(19,4),(19,6),(20,2),(20,3),(20,4),(20,6),(21,2),(21,3),(21,6),(22,2),(22,3),(22,6),(23,1),(23,2),(23,3),(23,7),(24,2),(24,3),(24,7),(25,2),(25,3),(25,7),(26,2),(26,3),(26,7),(27,2),(27,3),(27,7),(28,2),(28,3),(28,7),(29,2),(29,3),(29,7),(30,1),(30,2),(30,3),(30,7),(30,8),(31,2),(31,3),(31,8),(32,2),(32,3),(32,8),(33,2),(33,3),(33,8),(34,2),(34,3),(34,7),(34,8),(35,1),(35,2),(35,3),(36,2),(36,3),(37,1),(37,2),(37,3),(38,2),(38,3),(39,2),(39,3),(40,2),(40,3),(41,1),(41,2),(41,3),(42,2),(42,3),(43,2),(43,3),(44,2),(44,3),(45,1),(45,2),(45,3),(45,4),(45,5),(45,6),(46,2),(46,3),(47,1),(47,2),(47,3),(47,7),(48,2),(48,3),(48,7),(49,1),(49,2),(49,3),(50,2),(50,3),(51,1),(51,2),(51,3),(52,1),(52,2),(52,3),(53,2),(53,3),(54,2),(54,3),(55,1),(55,2),(55,3),(56,2),(57,2),(57,3),(58,1),(58,2),(58,3),(58,5),(58,6),(59,2),(59,3),(60,2),(60,3),(61,2),(61,3),(62,1),(62,2),(62,3),(62,4),(62,5),(62,6),(63,1),(63,2),(63,3),(63,4),(63,5),(63,6),(64,2),(64,3),(65,1),(65,2),(65,3),(65,5),(65,6),(66,1),(66,2),(66,3),(66,5),(66,6),(67,1),(67,2),(67,3),(67,5),(67,6),(68,1),(68,2),(68,3),(68,5),(68,6),(69,2),(69,3),(70,2),(70,3),(71,2),(71,3),(72,1),(72,2),(72,3),(72,4),(72,5),(72,6),(72,7),(72,8),(73,1),(73,2),(73,3),(73,4),(73,5),(73,6),(73,7),(73,8),(74,1),(74,2),(74,3),(74,4),(74,5),(74,6),(74,7),(74,8),(75,1),(75,2),(75,3),(75,4),(75,5),(75,6),(75,7),(75,8),(76,2),(76,3),(77,1),(77,2),(77,3),(77,5),(77,6),(78,2),(78,3);
/*!40000 ALTER TABLE `role_has_permissions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `model_has_permissions`
--

DROP TABLE IF EXISTS `model_has_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `model_has_permissions` (
  `permission_id` bigint(20) unsigned NOT NULL,
  `model_type` varchar(255) NOT NULL,
  `model_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`permission_id`,`model_id`,`model_type`),
  KEY `model_has_permissions_model_id_model_type_index` (`model_id`,`model_type`),
  CONSTRAINT `model_has_permissions_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `model_has_permissions`
--

LOCK TABLES `model_has_permissions` WRITE;
/*!40000 ALTER TABLE `model_has_permissions` DISABLE KEYS */;
/*!40000 ALTER TABLE `model_has_permissions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `model_has_roles`
--

DROP TABLE IF EXISTS `model_has_roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `model_has_roles` (
  `role_id` bigint(20) unsigned NOT NULL,
  `model_type` varchar(255) NOT NULL,
  `model_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`role_id`,`model_id`,`model_type`),
  KEY `model_has_roles_model_id_model_type_index` (`model_id`,`model_type`),
  CONSTRAINT `model_has_roles_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `model_has_roles`
--

LOCK TABLES `model_has_roles` WRITE;
/*!40000 ALTER TABLE `model_has_roles` DISABLE KEYS */;
INSERT INTO `model_has_roles` VALUES (1,'App\\Models\\User',5),(2,'App\\Models\\User',1),(4,'App\\Models\\User',3),(5,'App\\Models\\User',2),(6,'App\\Models\\User',4);
/*!40000 ALTER TABLE `model_has_roles` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-11-29 10:15:45
