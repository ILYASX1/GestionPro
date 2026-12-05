# GestionPro

**A Web-Based Application for Managing Clients, Quotes, Invoices and Payments**

GestionPro is a web application designed to simplify and centralize business management operations. It allows administrators and managers to manage clients, products, quotes, invoices, payments, reminders and notifications through a centralized interface.

The project is developed using React for the frontend, Laravel for the backend API, and MySQL for data storage. Docker and Docker Compose are used to containerize and run the application.

---

## 1. Main Features

### Authentication and User Management
- User authentication and login.
- Role-based access control.
- Administrator and manager accounts.
- Protected application resources.

### Client Management
- Add new clients.
- View client information.
- Update client details.
- Delete clients.
- Assign clients to managers.

### Product Management
- Add and manage products.
- Update product information.
- Delete products.
- Manage product descriptions and prices.

### Quotes Management
- Create quotes for clients.
- Add products and quantities.
- Calculate quote totals.
- Manage quote information.

### Invoices Management
- Create invoices.
- Manage invoice details.
- Track invoice amounts and statuses.
- Associate invoices with clients.

### Payments Management
- Record payments.
- Track paid and unpaid amounts.
- Monitor payment information.

### Reminders and Notifications
- Manage payment reminders.
- Track outstanding invoices.
- Display application notifications.

---

## 2. Technologies Used

| Component | Technology |
|---|---|
| Frontend | React.js |
| Backend | Laravel |
| Programming languages | JavaScript, PHP |
| Database | MySQL |
| API | REST API |
| Frontend web server | Nginx |
| Backend web server | Apache |
| Containerization | Docker |
| Container orchestration | Docker Compose |
| Development environment | Visual Studio Code |
| Version control | Git and GitHub |

---

## 3. Project Architecture

GestionPro follows a client-server architecture.

The application contains three main components:

**Frontend — React**

The frontend provides the user interface and communicates with the backend through HTTP requests.

**Backend — Laravel**

The backend handles business logic, authentication, authorization, data validation and API requests.

**Database — MySQL**

MySQL stores application information, including users, clients, products, quotes, invoices and payments.

### Communication Flow

1. The user interacts with the React application.
2. React sends an HTTP request to the Laravel API.
3. Laravel processes the request.
4. Laravel communicates with the MySQL database when necessary.
5. The backend returns a response to React.
6. React updates the interface.

---

## 4. Project Structure

```text
Projet-web21/
│
├── frontend/
│   └── react/
│       ├── public/
│       ├── src/
│       ├── Dockerfile
│       ├── nginx.conf
│       ├── .dockerignore
│       └── package.json
│
├── backend/
│   └── laravel/
│       ├── app/
│       ├── bootstrap/
│       ├── config/
│       ├── database/
│       ├── docker/
│       │   ├── apache/
│       │   └── entrypoint/
│       ├── public/
│       ├── resources/
│       ├── routes/
│       ├── storage/
│       ├── Dockerfile
│       ├── composer.json
│       └── .dockerignore
│
├── .env.docker.example
├── .gitignore
├── docker-compose.yml
└── README.md
```

---

## 5. Prerequisites

To run GestionPro using Docker, you need:

- Git
- Docker Desktop
- Docker Compose
- Windows, Linux or macOS

On Windows, Docker Desktop can use WSL 2 as its backend.

---

## 6. Installation and Configuration

### Step 1 — Clone the Repository

```bash
git clone https://github.com/ILYASX1/GestionPro
```

Navigate to the project directory:

```bash
cd Projet-web21
```

### Step 2 — Configure Environment Variables

Create the Docker environment file from the example:

**Windows PowerShell:**

```powershell
Copy-Item .env.docker.example .env.docker
```

**Linux / macOS:**

```bash
cp .env.docker.example .env.docker
```

Open `.env.docker` and configure the environment variables.

Use secure passwords for your own environment.

**Important:** Never upload `.env.docker` to GitHub.

### Step 3 — Start Docker Desktop

Make sure Docker Desktop is running.

Verify Docker installation:

```bash
docker --version
docker compose version
```

### Step 4 — Build and Start the Application

From the project root, execute:

```bash
docker compose --env-file .env.docker up -d --build
```

This command builds the application images when necessary and starts the containers in detached mode.

### Step 5 — Verify the Containers

```bash
docker compose --env-file .env.docker ps
```

Check that the frontend, backend and database containers are running.

The database should report a healthy status when its health check succeeds.

---

## 7. Accessing the Application

Once the containers are running, access the application through the following addresses:

| Service | URL |
|---|---|
| React Frontend | http://localhost:3000 |
| Laravel Backend | http://localhost:8000 |
| Laravel API | http://localhost:8000/api |
| MySQL | localhost:3307 |

The MySQL service is exposed on port `3307` on the host and uses port `3306` inside the Docker network.

---

## 8. Docker Architecture

The application uses Docker Compose to manage three main services.

### Frontend Container

- Runs the React application.
- Uses Nginx to serve the production frontend build.
- Exposes port 3000 on the host.

### Backend Container

- Runs the Laravel application.
- Uses Apache and PHP.
- Handles API requests.
- Exposes port 8000 on the host.

### Database Container

- Runs MySQL 8.
- Stores application data.
- Uses a persistent Docker volume.

### Container Communication

The containers communicate through the Docker Compose network.

```text
           USER
             |
             v
      React Frontend
       (Nginx: 80)
             |
       Host Port 3000
             |
             v
       Laravel Backend
        (Apache: 80)
             |
       Host Port 8000
             |
             v
         MySQL 8
       (Container: 3306)
             |
       Host Port 3307
```

---

## 9. Database Persistence

The MySQL database uses a named Docker volume to preserve data.

This means that database information is retained when containers are stopped or restarted.

Useful commands:

Stop the containers:

```bash
docker compose --env-file .env.docker stop
```

Start the containers again:

```bash
docker compose --env-file .env.docker up -d
```

View container status:

```bash
docker compose --env-file .env.docker ps
```

View application logs:

```bash
docker compose --env-file .env.docker logs
```

View logs for a specific service:

```bash
docker compose --env-file .env.docker logs backend
```

Stop and remove containers and the Compose network:

```bash
docker compose --env-file .env.docker down
```

**Warning:** Avoid `docker compose down -v` unless you intentionally want to remove the persistent database volume and its stored data.

For important data, maintain separate database backups.

---

## 10. Environment Variables and Security

The project uses environment variables to configure the application.

The `.env.docker.example` file provides an example configuration.

The actual `.env.docker` file contains local environment settings and must remain private.

Security recommendations:

- Never publish passwords or database credentials.
- Never commit private `.env` files.
- Use strong passwords.
- Disable application debug mode in production.
- Configure appropriate production environment variables.
- Use HTTPS when deploying publicly.
- Protect API endpoints using authentication and authorization.

---

## 11. Development and Maintenance

The project is managed using Git and GitHub.

To check the current Git status:

```bash
git status
```

To add changes:

```bash
git add .
```

To create a commit:

```bash
git commit -m "Describe your changes"
```

To push changes:

```bash
git push origin main
```

---

## 12. Troubleshooting

### Docker containers are not starting

Check that Docker Desktop is running:

```bash
docker info
```

### Check container status

```bash
docker compose --env-file .env.docker ps
```

### View error logs

```bash
docker compose --env-file .env.docker logs
```

### Frontend cannot communicate with the backend

Verify that the backend container is running and that the API URL and frontend Nginx proxy configuration are correct.

### Database connection problems

Verify the database credentials in `.env.docker` and make sure the database container is healthy.

Remember that changing MySQL passwords in the environment file does not automatically change credentials in an already initialized persistent database.

---

## 13. Future Improvements

Possible future improvements include:

- Deployment to a public hosting platform.
- Automated testing.
- Improved reporting and statistics.
- PDF generation for quotes and invoices.
- Additional security improvements.
- Automated database backups.

---

## 14. Academic Context

**Project:** GestionPro  
**Institution:** Faculté des Sciences d'Agadir (FSA Agadir)  
**Program:** Ingénierie Logiciels et Technologies Informatiques

---

## 15. Author

**Developed by:** Ilyass Errami

---

*GestionPro — Simplifying business management through technology.*