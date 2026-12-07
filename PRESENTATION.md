# Open the shared MyPark presentation

1. Pull the latest project from GitHub or use **Sync Changes** in VS Code.
2. Start **MySQL** in XAMPP.
3. Open a PowerShell terminal in the project folder and run:

   ```powershell
   .\scripts\start-presentation.ps1
   ```

4. Open [MyPark at 127.0.0.1:8001](http://127.0.0.1:8001/). Use **Test accounts** on the sign-in page for Member, Staff, Admin, and Super Admin.

The first launch imports the fictional records into your local MySQL database, **mypark_team_presentation**. Reopening keeps the imported records and any changes you make on that computer. Parking sessions still update when their stored start or end times arrive. New activity on one computer stays in its own MySQL database.

The launcher uses the usual XAMPP paths and MySQL port 3306. If web port 8001 is busy, add **-Port 8002**. The terminal prints the address to open. Use **-PrepareOnly** to import the database by itself.
