CREATE DATABASE IF NOT EXISTS `blog_analytics_db`;
USE `blog_analytics_db`;

CREATE TABLE IF NOT EXISTS `site_analytics` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `visit_date` date NOT NULL,
  `visitors` int(11) NOT NULL DEFAULT 0,
  `ad_clicks` int(11) NOT NULL DEFAULT 0,
  `earnings` decimal(10,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Insert sample records so the dashboard isn't empty when loaded
INSERT INTO `site_analytics` (`visit_date`, `visitors`, `ad_clicks`, `earnings`) VALUES
('2026-07-01', 1250, 65, 45.25),
('2026-06-30', 980, 42, 28.90),
('2026-06-29', 1420, 88, 62.10),
('2026-06-28', 1100, 55, 38.00);