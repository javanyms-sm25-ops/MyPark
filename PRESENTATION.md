# Open the shared MyPark presentation

Pull the latest project from GitHub and start **MySQL** in XAMPP.

## Use your usual local MyPark database

In phpMyAdmin, import **sql/database.sql** from the project. This one file creates the schema and adds the shared fictional activity when the standard workspace is empty. In phpMyAdmin, select **mypark_sabah** and open **bookings** to check for 59 parking sessions. Sign in to your usual local MyPark address and refresh the page.

If the shared workspace already has activity or uses a different parking catalog, the import keeps that data. You can open the shared records in a separate local preview instead.

## Start a separate preview

Open PowerShell in the project folder and run:

   ```powershell
   .\scripts\start-presentation.ps1
   ```

Open [127.0.0.1:8001](http://127.0.0.1:8001/). If port 8001 is busy, add **-Port 8002**. The launcher imports the same **sql/database.sql** file into **mypark_team_presentation**. Use the **Test accounts** on the sign-in page for Member, Staff, Admin, and Super Admin. To use the shared records in a running PHP preview on port 8000, run the launcher with **-ConnectPreviewPort 8000**.
