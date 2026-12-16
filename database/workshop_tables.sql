USE [MuOnline];
GO

IF OBJECT_ID('[dbo].[WEB_WORKSHOP_CONFIG]', 'U') IS NULL
BEGIN
    CREATE TABLE [dbo].[WEB_WORKSHOP_CONFIG] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [coin_type] VARCHAR(20) NOT NULL DEFAULT ('WCoinC'),
        [max_level] INT NOT NULL DEFAULT (13),
        [price_per_level] INT NOT NULL DEFAULT (15),
        [max_option] INT NOT NULL DEFAULT (7),
        [price_per_option] INT NOT NULL DEFAULT (10),
        [allow_luck] BIT NOT NULL DEFAULT (1),
        [price_luck] INT NOT NULL DEFAULT (30),
        [allow_skill] BIT NOT NULL DEFAULT (1),
        [price_skill] INT NOT NULL DEFAULT (30),
        [max_exc_opts] INT NOT NULL DEFAULT (6),
        [price_per_exc] INT NOT NULL DEFAULT (40),
        [is_active] BIT NOT NULL DEFAULT (1),
        [updated_at] DATETIME NOT NULL DEFAULT (GETDATE())
    );
END
GO

IF COL_LENGTH('[dbo].[WEB_WORKSHOP_CONFIG]', 'allow_luck') IS NULL
    ALTER TABLE [dbo].[WEB_WORKSHOP_CONFIG] ADD [allow_luck] BIT NOT NULL DEFAULT (1);
IF COL_LENGTH('[dbo].[WEB_WORKSHOP_CONFIG]', 'allow_skill') IS NULL
    ALTER TABLE [dbo].[WEB_WORKSHOP_CONFIG] ADD [allow_skill] BIT NOT NULL DEFAULT (1);
IF COL_LENGTH('[dbo].[WEB_WORKSHOP_CONFIG]', 'is_active') IS NULL
    ALTER TABLE [dbo].[WEB_WORKSHOP_CONFIG] ADD [is_active] BIT NOT NULL DEFAULT (1);
IF COL_LENGTH('[dbo].[WEB_WORKSHOP_CONFIG]', 'updated_at') IS NULL
    ALTER TABLE [dbo].[WEB_WORKSHOP_CONFIG] ADD [updated_at] DATETIME NOT NULL DEFAULT (GETDATE());
GO

IF NOT EXISTS (SELECT 1 FROM [dbo].[WEB_WORKSHOP_CONFIG])
BEGIN
    INSERT INTO [dbo].[WEB_WORKSHOP_CONFIG]
        ([coin_type], [max_level], [price_per_level], [max_option], [price_per_option], [allow_luck], [price_luck], [allow_skill], [price_skill], [max_exc_opts], [price_per_exc], [is_active])
    VALUES
        ('WCoinC', 13, 15, 7, 10, 1, 30, 1, 30, 6, 40, 1);
END
GO
