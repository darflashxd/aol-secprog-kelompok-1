USE `aol_secprog`;

-- Insert Sample Categories
INSERT INTO `categories` (`id`, `name`, `description`) VALUES
(1, 'Hardware Security Keys', 'FIDO2 / U2F Hardware authentication keys and dongles'),
(2, 'Network Defense Devices', 'Hardware firewalls, routers, and secure VPN appliances'),
(3, 'Cybersecurity Books', 'Textbooks, penetration testing guides, and reference materials')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);
