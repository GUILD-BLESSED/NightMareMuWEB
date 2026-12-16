-- ============================================================================
-- SISTEMA RMT INDEPENDIENTE PARA MU ONLINE (SQL Server 2008 R2 - 2022)
-- Compatible con Season 6 (16 Bytes / 32 Bytes auto-detectable en PHP)
-- ============================================================================

USE [MuOnline]
GO

-- 1. Agregar columnas de saldo RMT a la tabla MEMB_INFO
IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID(N'[dbo].[MEMB_INFO]') AND name = 'RMT_Points')
BEGIN
    ALTER TABLE [dbo].[MEMB_INFO] ADD [RMT_Points] DECIMAL(10,2) NOT NULL DEFAULT 0.00;
END
GO

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID(N'[dbo].[MEMB_INFO]') AND name = 'RMT_Pending')
BEGIN
    ALTER TABLE [dbo].[MEMB_INFO] ADD [RMT_Pending] DECIMAL(10,2) NOT NULL DEFAULT 0.00;
END
GO

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID(N'[dbo].[MEMB_INFO]') AND name = 'RMT_Withdrawable')
BEGIN
    ALTER TABLE [dbo].[MEMB_INFO] ADD [RMT_Withdrawable] DECIMAL(10,2) NOT NULL DEFAULT 0.00;
END
GO

-- 2. Tabla del Banco Web (Items extraídos del baúl del juego)
IF NOT EXISTS (SELECT * FROM sys.objects WHERE object_id = OBJECT_ID(N'[dbo].[RMT_WebBank]') AND type in (N'U'))
BEGIN
CREATE TABLE [dbo].[RMT_WebBank](
    [BankID] [int] IDENTITY(1,1) NOT NULL PRIMARY KEY,
    [AccountID] [varchar](10) NOT NULL,
    [ItemHex] [varchar](64) NOT NULL,
    [ItemName] [varchar](100) NOT NULL,
    [ItemCategory] [int] NOT NULL DEFAULT 0,
    [ItemIndex] [int] NOT NULL DEFAULT 0,
    [ItemLevel] [int] NOT NULL DEFAULT 0,
    [ItemSerial] [varchar](16) NOT NULL,
    [DateDeposited] [datetime] NOT NULL DEFAULT GETDATE()
)
END
GO

-- 3. Tabla del Mercado Web P2P
IF NOT EXISTS (SELECT * FROM sys.objects WHERE object_id = OBJECT_ID(N'[dbo].[RMT_Market]') AND type in (N'U'))
BEGIN
CREATE TABLE [dbo].[RMT_Market](
    [MarketID] [int] IDENTITY(1,1) NOT NULL PRIMARY KEY,
    [SellerAccount] [varchar](10) NOT NULL,
    [ListingType] [varchar](20) NOT NULL, -- 'ITEM', 'JEWEL', 'ZEN', 'CHARACTER'
    [ItemHex] [varchar](64) NULL,
    [ItemName] [varchar](100) NOT NULL,
    [ItemSerial] [varchar](16) NULL,
    [Quantity] [bigint] NOT NULL DEFAULT 1,
    [CharacterName] [varchar](10) NULL,
    [PricePoints] [decimal](10,2) NOT NULL,
    [Status] [int] NOT NULL DEFAULT 0, -- 0: Activo, 1: Vendido, 2: Expirado/Cancelado
    [BuyerAccount] [varchar](10) NULL,
    [DateListed] [datetime] NOT NULL DEFAULT GETDATE(),
    [DateExpires] [datetime] NOT NULL,
    [DateSold] [datetime] NULL
)
END
GO

-- 4. Historial de Ventas y Escrow (Retención de 24h)
IF NOT EXISTS (SELECT * FROM sys.objects WHERE object_id = OBJECT_ID(N'[dbo].[RMT_EscrowLogs]') AND type in (N'U'))
BEGIN
CREATE TABLE [dbo].[RMT_EscrowLogs](
    [EscrowID] [int] IDENTITY(1,1) NOT NULL PRIMARY KEY,
    [MarketID] [int] NOT NULL,
    [SellerAccount] [varchar](10) NOT NULL,
    [BuyerAccount] [varchar](10) NOT NULL,
    [GrossPoints] [decimal](10,2) NOT NULL,
    [FeePoints] [decimal](10,2) NOT NULL,
    [NetPoints] [decimal](10,2) NOT NULL,
    [Status] [int] NOT NULL DEFAULT 0, -- 0: Retenido (24h), 1: Liberado a Retirable, 2: Reembolsado por disputa
    [DateCreated] [datetime] NOT NULL DEFAULT GETDATE(),
    [ReleaseDate] [datetime] NOT NULL
)
END
GO

-- 5. Solicitudes de Donación (Compra de Puntos: 1 USD = 10 Puntos)
IF NOT EXISTS (SELECT * FROM sys.objects WHERE object_id = OBJECT_ID(N'[dbo].[RMT_Donations]') AND type in (N'U'))
BEGIN
CREATE TABLE [dbo].[RMT_Donations](
    [DonationID] [int] IDENTITY(1,1) NOT NULL PRIMARY KEY,
    [AccountID] [varchar](10) NOT NULL,
    [AmountUSD] [decimal](10,2) NOT NULL,
    [PointsToCredit] [decimal](10,2) NOT NULL,
    [PaymentMethod] [varchar](50) NOT NULL,
    [ReferenceNumber] [varchar](100) NOT NULL,
    [CreatorCode] [varchar](30) NULL,
    [Status] [int] NOT NULL DEFAULT 0, -- 0: Pendiente, 1: Aprobado, 2: Rechazado
    [DateSubmitted] [datetime] NOT NULL DEFAULT GETDATE(),
    [DateProcessed] [datetime] NULL
)
END
GO

-- 6. Solicitudes de Retiro de Ganancias (Puntos -> Dólares)
IF NOT EXISTS (SELECT * FROM sys.objects WHERE object_id = OBJECT_ID(N'[dbo].[RMT_Withdrawals]') AND type in (N'U'))
BEGIN
CREATE TABLE [dbo].[RMT_Withdrawals](
    [WithdrawID] [int] IDENTITY(1,1) NOT NULL PRIMARY KEY,
    [AccountID] [varchar](10) NOT NULL,
    [PointsWithdrawn] [decimal](10,2) NOT NULL,
    [AmountUSD] [decimal](10,2) NOT NULL,
    [PaymentMethod] [varchar](50) NOT NULL, -- Binance, Pago Movil, Transferencia
    [PaymentDetails] [varchar](255) NOT NULL,
    [Status] [int] NOT NULL DEFAULT 0, -- 0: Pendiente, 1: Pagado, 2: Rechazado (devuelve puntos)
    [AdminNote] [varchar](255) NULL,
    [DateRequested] [datetime] NOT NULL DEFAULT GETDATE(),
    [DatePaid] [datetime] NULL
)
END
GO
