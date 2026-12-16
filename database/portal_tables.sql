-- ============================================================================
-- Script SQL para SQL Server 2019 - Tablas Auxiliares del Portal Web
-- Base de datos: MuOnline
-- ============================================================================

USE [MuOnline];
GO

-- 1. Tabla de Noticias del Portal
IF NOT EXISTS (SELECT * FROM sys.objects WHERE object_id = OBJECT_ID(N'[dbo].[WEB_NEWS]') AND type in (N'U'))
BEGIN
    CREATE TABLE [dbo].[WEB_NEWS](
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [title] NVARCHAR(150) NOT NULL,
        [category] NVARCHAR(50) NOT NULL DEFAULT N'ANUNCIO',
        [content] NVARCHAR(MAX) NOT NULL,
        [author] NVARCHAR(50) NOT NULL DEFAULT N'Administración',
        [created_at] DATETIME NOT NULL DEFAULT GETDATE()
    );

    INSERT INTO [dbo].[WEB_NEWS] ([title], [category], [content], [author])
    VALUES
    (N'¡Apertura Oficial Season 6 Episodio 3!', N'LANZAMIENTO', N'Bienvenidos a MU NIGHTMARE. Experiencia 500x, Drop 20x, máximo de puntos 65,000 y eventos activos cada hora en Lorencia, Devias y Kanturu.', N'Admin'),
    (N'Castle Siege & Torneos Semanales', N'EVENTOS', N'Prepara tu Guild y reclama el trono del Valle de Loren. Premios en WCoinC y ítems exclusivos para el clan ganador.', N'GameMaster');
END
GO

-- 2. Tabla de Chat Global en Tiempo Real (Plaza de Lorencia)
IF NOT EXISTS (SELECT * FROM sys.objects WHERE object_id = OBJECT_ID(N'[dbo].[WEB_CHAT]') AND type in (N'U'))
BEGIN
    CREATE TABLE [dbo].[WEB_CHAT](
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [username] NVARCHAR(20) NOT NULL,
        [message] NVARCHAR(255) NOT NULL,
        [created_at] DATETIME NOT NULL DEFAULT GETDATE()
    );

    INSERT INTO [dbo].[WEB_CHAT] ([username], [message])
    VALUES
    (N'Sistema', N'¡Bienvenido a la Plaza de Lorencia! Inicia sesión para chatear en tiempo real.');
END
GO
