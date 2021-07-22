import axios from 'axios';
import config from '../config/config';

export class CatalogService {
	private resourcePath = '/api/assetsvc/v1/clusters/default/namespaces/kubeapps';

	public setResourcePath( resourcePath : string ) {
		this.resourcePath = resourcePath;
	}

	public async get( requestPath : string ) : Promise<any> {
		const url = config.clusterUrl + this.resourcePath + requestPath;
		const response = await axios.get( url, {
			headers: {
				'Authorization': 'Bearer ' + config.clusterBearerToken,
				'Content-Type': 'application/json'
			}
		} );

		if ( 'string' === typeof response ) {
			throw Error( 'Invalid route. Response is not json.' );
		}

		return response.data;
	}
}