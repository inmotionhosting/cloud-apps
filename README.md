# Notes

Updating the KubeApps Deployment
```
helm upgrade kubeapps --namespace kubeapps \
 --set frontend.service.nodePort=31000 \
 --set frontend.service.type=NodePort \
 --set postgresql.postgresqlPassword=$POSTGRESQL_PASSWORD \
  bitnami/kubeapps