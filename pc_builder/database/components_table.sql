-- Create components table
CREATE TABLE IF NOT EXISTS `components` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `user_id` INT NOT NULL,
    `name` VARCHAR(255) NOT NULL,
    `category` VARCHAR(50) NOT NULL,
    `brand` VARCHAR(100) NOT NULL,
    `price` DECIMAL(10,2) NOT NULL,
    `stock` INT NOT NULL DEFAULT 0,
    `description` TEXT,
    `performance` VARCHAR(50),
    `image` VARCHAR(255),
    `specifications` JSON,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    INDEX `idx_category` (`category`),
    INDEX `idx_user_id` (`user_id`),
    INDEX `idx_brand` (`brand`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create a lookup table for component categories
CREATE TABLE IF NOT EXISTS `component_categories` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `name` VARCHAR(50) NOT NULL UNIQUE,
    `description` TEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insert default component categories
INSERT INTO `component_categories` (`name`, `description`) VALUES 
('CPU', 'Central Processing Unit'),
('GPU', 'Graphics Processing Unit'),
('Motherboard', 'Main Circuit Board'),
('RAM', 'Random Access Memory'),
('Storage', 'Storage Devices (HDD/SSD)'),
('PSU', 'Power Supply Unit'),
('Case', 'Computer Case'),
('Cooling', 'Cooling Systems'),
('Monitor', 'Display Monitors'),
('Keyboard', 'Computer Keyboards'),
('Mouse', 'Computer Mouse'),
('Others', 'Other PC Components')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`);

-- Add indexes for better performance
CREATE INDEX IF NOT EXISTS `idx_component_price` ON `components` (`price`);
CREATE INDEX IF NOT EXISTS `idx_component_stock` ON `components` (`stock`);
CREATE INDEX IF NOT EXISTS `idx_component_created` ON `components` (`created_at`);