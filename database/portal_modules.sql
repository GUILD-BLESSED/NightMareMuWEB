-- Configuración de módulos visibles y disponibles en el portal.
USE [MuOnline];
GO

IF OBJECT_ID(N'[dbo].[WEB_PORTAL_MODULES]', N'U') IS NULL
BEGIN
    CREATE TABLE [dbo].[WEB_PORTAL_MODULES] (
        [module_key] NVARCHAR(64) NOT NULL PRIMARY KEY,
        [is_active] BIT NOT NULL CONSTRAINT [DF_WEB_PORTAL_MODULES_is_active] DEFAULT (1),
        [updated_at] DATETIME NOT NULL CONSTRAINT [DF_WEB_PORTAL_MODULES_updated_at] DEFAULT (GETDATE())
    );
END
GO

MERGE [dbo].[WEB_PORTAL_MODULES] AS target
USING (VALUES
    (N'webshop', 1),
    (N'forja', 1),
    (N'repartir_puntos', 1),
    (N'comprar_vip', 1),
    (N'comprar_coins', 1)
) AS source ([module_key], [is_active])
ON target.[module_key] = source.[module_key]
WHEN NOT MATCHED THEN
    INSERT ([module_key], [is_active]) VALUES (source.[module_key], source.[is_active]);
GO
