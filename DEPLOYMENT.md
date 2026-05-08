# Advanced Deployment Guide: CI/CD & Kubernetes

This project is now equipped with professional-grade deployment tools including Dockerization, Kubernetes orchestration, and automated CI/CD pipelines.

## 1. Local Development with Docker Compose

To run the entire stack locally (PHP + MySQL + WhatsApp Service):

```bash
docker-compose up --build
```

- **PHP App**: http://localhost:8080
- **WhatsApp API**: http://localhost:3001
- **MySQL**: localhost:3306

## 2. GitHub Actions CI/CD

This system uses a dual-repository CI/CD setup:
1. **hit-FUNNEL Repo**: Builds the PHP App image (`ghcr.io/digitifyou/hit-funnel`).
2. **whatsapp Repo**: Builds the WhatsApp Service image (`ghcr.io/digitifyou/whatsapp`).
Both images are pushed to the **GitHub Container Registry (GHCR)** upon pushing to the `main` branch.

## 3. Kubernetes Orchestration

The `k8s/` directory contains manifests to deploy the system to a Kubernetes cluster.

### Setup Order:
1. **Namespace**: `kubectl apply -f k8s/namespace.yaml`
2. **Secrets & Config**: `kubectl apply -f k8s/config.yaml`
3. **Database**: `kubectl apply -f k8s/mysql.yaml`
4. **Services**:
   - `kubectl apply -f k8s/wa-service.yaml`
   - `kubectl apply -f k8s/php-app.yaml`
5. **Ingress**: `kubectl apply -f k8s/ingress.yaml`

### 4. Production Domain & SSL

We are using `app.qualifiedflow.com` for the main application.

#### Steps to enable SSL:
1. **Install Nginx Ingress Controller**:
   ```bash
   kubectl apply -f https://raw.githubusercontent.com/kubernetes/ingress-nginx/main/deploy/static/provider/cloud/deploy.yaml
   ```
2. **Install Cert-Manager**:
   ```bash
   kubectl apply -f https://github.com/cert-manager/cert-manager/releases/download/v1.13.0/cert-manager.yaml
   ```
3. **Configure DNS**: Point `app.qualifiedflow.com` and `wa-api.qualifiedflow.com` to the external IP of your Ingress Controller's LoadBalancer.

### Key Features:
- **Persistence**: MySQL and WhatsApp sessions use `PersistentVolumeClaims` to ensure data isn't lost if containers restart.
- **Scalability**: The PHP App is configured with 2 replicas for high availability.
- **Isolation**: Everything runs in the `quiz-funnel` namespace.

## 5. Scaling & Performance
- **WhatsApp Service**: Note that `whatsapp-web.js` is memory-intensive due to Chromium. We have set resource limits (1GB RAM) in `k8s/wa-service.yaml`.
- **Database**: In a production K8s environment, consider using a managed database service (RDS, Cloud SQL) instead of the local MySQL pod for better reliability.

## 6. Registry Authentication
If your GitHub Container Registry images are private, you must add an `imagePullSecret` to the Kubernetes deployments:
```bash
kubectl create secret docker-registry ghcr-secret --docker-server=ghcr.io --docker-username=<GITHUB_USERNAME> --docker-password=<PERSONAL_ACCESS_TOKEN> --namespace=quiz-funnel
```
Then add `imagePullSecrets: [{name: ghcr-secret}]` to the pod spec in `php-app.yaml` and `wa-service.yaml`.
