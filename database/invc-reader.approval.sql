-- Owner approval required. Run on the local INVC SQL Server only.
-- Set a new password in the query editor. Keep the edited secret out of Git.
USE [INV];
SET NOCOUNT ON;
SET XACT_ABORT ON;

DECLARE @Password nvarchar(4000) = NULL;

IF @Password IS NULL OR LEN(@Password) < 16 OR LEN(@Password) > 128
   OR CHARINDEX(N'''', @Password) > 0
    THROW 51000, 'Supply a new 16-128 character password without single quotes.', 1;

IF OBJECT_ID(N'dbo.INV_MD', N'U') IS NULL
    THROW 51001, 'Expected table INV.dbo.INV_MD was not found.', 1;

IF SUSER_ID(N'invc_stock_reader') IS NOT NULL
   OR DATABASE_PRINCIPAL_ID(N'invc_stock_reader') IS NOT NULL
    THROW 51002, 'Account already exists. Review existing grants before making changes.', 1;

DECLARE @CreateLogin nvarchar(max) = N'CREATE LOGIN [invc_stock_reader] WITH PASSWORD = '
    + QUOTENAME(@Password, '''')
    + N', DEFAULT_DATABASE = [INV], CHECK_POLICY = ON, CHECK_EXPIRATION = OFF;';

BEGIN TRY
    BEGIN TRANSACTION;
    EXEC sys.sp_executesql @CreateLogin;
    CREATE USER [invc_stock_reader] FOR LOGIN [invc_stock_reader];
    GRANT SELECT ON OBJECT::[dbo].[INV_MD] TO [invc_stock_reader];
    COMMIT TRANSACTION;
END TRY
BEGIN CATCH
    IF XACT_STATE() <> 0 ROLLBACK TRANSACTION;
    THROW;
END CATCH;

-- After approval and creation, sign in as invc_stock_reader and run:
-- SELECT HAS_PERMS_BY_NAME('dbo.INV_MD','OBJECT','SELECT') AS can_select,
--        HAS_PERMS_BY_NAME('dbo.INV_MD','OBJECT','INSERT') AS can_insert,
--        HAS_PERMS_BY_NAME('dbo.INV_MD','OBJECT','UPDATE') AS can_update,
--        HAS_PERMS_BY_NAME('dbo.INV_MD','OBJECT','DELETE') AS can_delete,
--        HAS_PERMS_BY_NAME('dbo.INV_MD','OBJECT','ALTER')  AS can_alter;
-- Expected: 1, 0, 0, 0, 0. Review any permissions inherited from public.
