-- ============================================================================
-- Script SQL para SQL Server 2019 - Módulo WebShop (Season 6 Episodio 3)
-- Base de datos: MuOnline
-- ============================================================================

USE [MuOnline];
GO

-- 1. Tabla de Ítems configurables del WebShop
IF NOT EXISTS (SELECT * FROM sys.objects WHERE object_id = OBJECT_ID(N'[dbo].[WEB_SHOP_ITEMS]') AND type in (N'U'))
BEGIN
    CREATE TABLE [dbo].[WEB_SHOP_ITEMS](
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [item_sec] INT NOT NULL,
        [item_idx] INT NOT NULL,
        [item_name] NVARCHAR(100) NOT NULL,
        [category] NVARCHAR(40) NOT NULL DEFAULT N'GENERAL',
        [opt_type] NVARCHAR(20) NOT NULL DEFAULT N'misc',
        [width_x] TINYINT NOT NULL DEFAULT 1,
        [height_y] TINYINT NOT NULL DEFAULT 1,
        [base_dur] TINYINT NOT NULL DEFAULT 1,
        [has_skill_avail] TINYINT NOT NULL DEFAULT 0,
        [is_380_avail] TINYINT NOT NULL DEFAULT 0,
        [image_path] NVARCHAR(255) NOT NULL DEFAULT N'',
        [coin_type] VARCHAR(15) NOT NULL DEFAULT 'WCoinC', -- WCoinC | WCoinP | GoblinPoint
        [base_price] INT NOT NULL DEFAULT 100,

        -- Límites y recargos configurables por ítem desde AdminCP
        [max_level] TINYINT NOT NULL DEFAULT 15,
        [price_per_level] INT NOT NULL DEFAULT 10,

        [max_option] TINYINT NOT NULL DEFAULT 7, -- 0..7 (x4 opción en hex)
        [price_per_option] INT NOT NULL DEFAULT 10,

        [allow_luck] TINYINT NOT NULL DEFAULT 1,
        [price_luck] INT NOT NULL DEFAULT 25,

        [allow_skill] TINYINT NOT NULL DEFAULT 1,
        [price_skill] INT NOT NULL DEFAULT 25,

        [max_exc_opts] TINYINT NOT NULL DEFAULT 6, -- 0..6 opciones Excellent
        [price_per_exc] INT NOT NULL DEFAULT 30,

        [allow_ancient] TINYINT NOT NULL DEFAULT 0, -- 0=No, 5=Set Anc 1, 6=Set Anc 2
        [price_ancient] INT NOT NULL DEFAULT 100,

        [allow_harmony] TINYINT NOT NULL DEFAULT 0,
        [price_harmony] INT NOT NULL DEFAULT 40,

        [allow_opt380] TINYINT NOT NULL DEFAULT 0,
        [price_opt380] INT NOT NULL DEFAULT 50,

        [max_sockets] TINYINT NOT NULL DEFAULT 0, -- 0..5 sockets vacíos (FF)
        [price_per_socket] INT NOT NULL DEFAULT 35,

        [is_active] TINYINT NOT NULL DEFAULT 1,
        [created_at] DATETIME NOT NULL DEFAULT GETDATE()
    );

    -- Ítems de ejemplo basados en tu Item.txt (Sección 0, 7, 12, 13, 14)
    INSERT INTO [dbo].[WEB_SHOP_ITEMS]
        ([item_sec], [item_idx], [item_name], [category], [opt_type], [width_x], [height_y], [base_dur], [has_skill_avail], [is_380_avail], [image_path], [coin_type], [base_price], [max_level], [price_per_level], [max_option], [price_per_option], [allow_luck], [price_luck], [allow_skill], [price_skill], [max_exc_opts], [price_per_exc], [allow_ancient], [price_ancient], [allow_harmony], [price_harmony], [allow_opt380], [price_opt380], [max_sockets], [price_per_socket], [is_active])
    VALUES
        (0, 22, N'Bone Blade', N'ESPADAS', N'weapon', 1, 4, 95, 1, 1, N'', 'WCoinC', 250, 15, 15, 7, 15, 1, 40, 1, 35, 6, 45, 0, 0, 1, 50, 1, 60, 0, 0, 1),
        (12, 36, N'Wing of Storm', N'ALAS / CAPAS', N'wing', 4, 3, 255, 0, 0, N'', 'WCoinC', 400, 15, 20, 7, 20, 1, 50, 0, 0, 4, 60, 0, 0, 0, 0, 0, 0, 0, 0, 1),
        (13, 201, N'Pet Goku Deus', N'PETS CUSTOM', N'misc', 1, 2, 255, 0, 0, N'', 'WCoinC', 350, 15, 10, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1);
END
GO

-- 2. Historial de compras del WebShop
IF NOT EXISTS (SELECT * FROM sys.objects WHERE object_id = OBJECT_ID(N'[dbo].[WEB_SHOP_LOGS]') AND type in (N'U'))
BEGIN
    CREATE TABLE [dbo].[WEB_SHOP_LOGS](
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [account_id] VARCHAR(20) NOT NULL,
        [character_name] VARCHAR(20) NOT NULL,
        [item_id] INT NOT NULL,
        [item_name] NVARCHAR(100) NOT NULL,
        [coin_type] VARCHAR(15) NOT NULL,
        [total_price] INT NOT NULL,
        [item_hex] VARCHAR(64) NOT NULL,
        [inv_slot] INT NOT NULL,
        [created_at] DATETIME NOT NULL DEFAULT GETDATE()
    );
END
GO

-- 3. Secuencia / Procedimiento seguro para generar Serial único de ítem (si no existe WZ_GetItemSerial)
IF NOT EXISTS (SELECT * FROM sys.objects WHERE object_id = OBJECT_ID(N'[dbo].[WEB_ITEM_SERIAL_SEQ]') AND type in (N'U'))
BEGIN
    CREATE TABLE [dbo].[WEB_ITEM_SERIAL_SEQ](
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [created_at] DATETIME NOT NULL DEFAULT GETDATE()
    );
END
GO

IF OBJECT_ID(N'[dbo].[sp_WebShop_NextSerial]', N'P') IS NOT NULL
    DROP PROCEDURE [dbo].[sp_WebShop_NextSerial];
GO

CREATE PROCEDURE [dbo].[sp_WebShop_NextSerial]
AS
BEGIN
    SET NOCOUNT ON;
    INSERT INTO [dbo].[WEB_ITEM_SERIAL_SEQ] DEFAULT VALUES;
    DECLARE @seq BIGINT = CAST(SCOPE_IDENTITY() AS BIGINT);
    -- Combina timestamp + secuencia para serial único de 4 bytes (8 hex)
    DECLARE @serial BIGINT = ((DATEDIFF(SECOND, '2020-01-01', GETUTCDATE()) & 65535) * 65536) + (@seq & 65535);
    SELECT CAST(@serial AS BIGINT) AS SerialVal;
END
GO



USE [MuOnline];
GO

IF COL_LENGTH('dbo.WEB_SHOP_ITEMS', 'item_sec') IS NULL
    ALTER TABLE [dbo].[WEB_SHOP_ITEMS] ADD [item_sec] INT NOT NULL DEFAULT (0);
IF COL_LENGTH('dbo.WEB_SHOP_ITEMS', 'item_idx') IS NULL
    ALTER TABLE [dbo].[WEB_SHOP_ITEMS] ADD [item_idx] INT NOT NULL DEFAULT (0);
IF COL_LENGTH('dbo.WEB_SHOP_ITEMS', 'width_a') IS NULL
    ALTER TABLE [dbo].[WEB_SHOP_ITEMS] ADD [width_a] INT NOT NULL DEFAULT (1);
IF COL_LENGTH('dbo.WEB_SHOP_ITEMS', 'height_y') IS NULL
    ALTER TABLE [dbo].[WEB_SHOP_ITEMS] ADD [height_y] INT NOT NULL DEFAULT (1);
IF COL_LENGTH('dbo.WEB_SHOP_ITEMS', 'opt_type') IS NULL
    ALTER TABLE [dbo].[WEB_SHOP_ITEMS] ADD [opt_type] VARCHAR(20) NOT NULL DEFAULT ('opt');
IF COL_LENGTH('dbo.WEB_SHOP_ITEMS', 'base_dur') IS NULL
    ALTER TABLE [dbo].[WEB_SHOP_ITEMS] ADD [base_dur] INT NOT NULL DEFAULT (255);
IF COL_LENGTH('dbo.WEB_SHOP_ITEMS', 'has_skill_avail') IS NULL
    ALTER TABLE [dbo].[WEB_SHOP_ITEMS] ADD [has_skill_avail] BIT NOT NULL DEFAULT (0);
IF COL_LENGTH('dbo.WEB_SHOP_ITEMS', 'is_w80_avail') IS NULL
    ALTER TABLE [dbo].[WEB_SHOP_ITEMS] ADD [is_w80_avail] BIT NOT NULL DEFAULT (0);
IF COL_LENGTH('dbo.WEB_SHOP_ITEMS', 'image_path') IS NULL
    ALTER TABLE [dbo].[WEB_SHOP_ITEMS] ADD [image_path] VARCHAR(255) NOT NULL DEFAULT ('');
IF COL_LENGTH('dbo.WEB_SHOP_ITEMS', 'coin_type') IS NULL
    ALTER TABLE [dbo].[WEB_SHOP_ITEMS] ADD [coin_type] VARCHAR(20) NOT NULL DEFAULT ('wcoins');
IF COL_LENGTH('dbo.WEB_SHOP_ITEMS', 'base_price') IS NULL
    ALTER TABLE [dbo].[WEB_SHOP_ITEMS] ADD [base_price] INT NOT NULL DEFAULT (0);
IF COL_LENGTH('dbo.WEB_SHOP_ITEMS', 'max_level') IS NULL
    ALTER TABLE [dbo].[WEB_SHOP_ITEMS] ADD [max_level] INT NOT NULL DEFAULT (15);
IF COL_LENGTH('dbo.WEB_SHOP_ITEMS', 'price_per_level') IS NULL
    ALTER TABLE [dbo].[WEB_SHOP_ITEMS] ADD [price_per_level] INT NOT NULL DEFAULT (0);
IF COL_LENGTH('dbo.WEB_SHOP_ITEMS', 'max_option') IS NULL
    ALTER TABLE [dbo].[WEB_SHOP_ITEMS] ADD [max_option] INT NOT NULL DEFAULT (7);
IF COL_LENGTH('dbo.WEB_SHOP_ITEMS', 'price_per_option') IS NULL
    ALTER TABLE [dbo].[WEB_SHOP_ITEMS] ADD [price_per_option] INT NOT NULL DEFAULT (0);
IF COL_LENGTH('dbo.WEB_SHOP_ITEMS', 'allow_luck') IS NULL
    ALTER TABLE [dbo].[WEB_SHOP_ITEMS] ADD [allow_luck] BIT NOT NULL DEFAULT (1);
IF COL_LENGTH('dbo.WEB_SHOP_ITEMS', 'price_luck') IS NULL
    ALTER TABLE [dbo].[WEB_SHOP_ITEMS] ADD [price_luck] INT NOT NULL DEFAULT (0);
IF COL_LENGTH('dbo.WEB_SHOP_ITEMS', 'allow_skill') IS NULL
    ALTER TABLE [dbo].[WEB_SHOP_ITEMS] ADD [allow_skill] BIT NOT NULL DEFAULT (1);
IF COL_LENGTH('dbo.WEB_SHOP_ITEMS', 'price_skill') IS NULL
    ALTER TABLE [dbo].[WEB_SHOP_ITEMS] ADD [price_skill] INT NOT NULL DEFAULT (0);
IF COL_LENGTH('dbo.WEB_SHOP_ITEMS', 'max_exc_opts') IS NULL
    ALTER TABLE [dbo].[WEB_SHOP_ITEMS] ADD [max_exc_opts] INT NOT NULL DEFAULT (6);
IF COL_LENGTH('dbo.WEB_SHOP_ITEMS', 'price_per_exc') IS NULL
    ALTER TABLE [dbo].[WEB_SHOP_ITEMS] ADD [price_per_exc] INT NOT NULL DEFAULT (0);
IF COL_LENGTH('dbo.WEB_SHOP_ITEMS', 'allow_ancient') IS NULL
    ALTER TABLE [dbo].[WEB_SHOP_ITEMS] ADD [allow_ancient] BIT NOT NULL DEFAULT (0);
IF COL_LENGTH('dbo.WEB_SHOP_ITEMS', 'price_ancient') IS NULL
    ALTER TABLE [dbo].[WEB_SHOP_ITEMS] ADD [price_ancient] INT NOT NULL DEFAULT (0);
IF COL_LENGTH('dbo.WEB_SHOP_ITEMS', 'allow_harmony') IS NULL
    ALTER TABLE [dbo].[WEB_SHOP_ITEMS] ADD [allow_harmony] BIT NOT NULL DEFAULT (0);
IF COL_LENGTH('dbo.WEB_SHOP_ITEMS', 'price_harmony') IS NULL
    ALTER TABLE [dbo].[WEB_SHOP_ITEMS] ADD [price_harmony] INT NOT NULL DEFAULT (0);
IF COL_LENGTH('dbo.WEB_SHOP_ITEMS', 'allow_opt380') IS NULL
    ALTER TABLE [dbo].[WEB_SHOP_ITEMS] ADD [allow_opt380] BIT NOT NULL DEFAULT (0);
IF COL_LENGTH('dbo.WEB_SHOP_ITEMS', 'price_opt380') IS NULL
    ALTER TABLE [dbo].[WEB_SHOP_ITEMS] ADD [price_opt380] INT NOT NULL DEFAULT (0);
IF COL_LENGTH('dbo.WEB_SHOP_ITEMS', 'max_sockets') IS NULL
    ALTER TABLE [dbo].[WEB_SHOP_ITEMS] ADD [max_sockets] INT NOT NULL DEFAULT (0);
IF COL_LENGTH('dbo.WEB_SHOP_ITEMS', 'price_per_socket') IS NULL
    ALTER TABLE [dbo].[WEB_SHOP_ITEMS] ADD [price_per_socket] INT NOT NULL DEFAULT (0);
GO

USE [MuOnline];
GO

IF COL_LENGTH('dbo.WEB_SHOP_ITEMS', 'width_x') IS NULL
    ALTER TABLE [dbo].[WEB_SHOP_ITEMS] ADD [width_x] INT NOT NULL DEFAULT (1);

IF COL_LENGTH('dbo.WEB_SHOP_ITEMS', 'is_380_avail') IS NULL
    ALTER TABLE [dbo].[WEB_SHOP_ITEMS] ADD [is_380_avail] BIT NOT NULL DEFAULT (0);
GO