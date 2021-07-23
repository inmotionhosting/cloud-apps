import axios from 'axios';
import config from '../config/config';

export class CatalogService {
	private resourcePath = '/api/assetsvc/v1/clusters/default/namespaces/kubeapps';

	public async get( requestPath : string ) : Promise<any> {
		requestPath = requestPath.replace(/\.\.\//g, '');
		const url = config.clusterUrl + this.resourcePath + requestPath;
		const response = await axios.get( url, { headers: this.getHeaders() } );

		if ( 'string' === typeof response ) {
			throw Error( 'Invalid route. Response is not json.' );
		}

		return response.data;
	}

	public async getLogo( requestPath : string ) : Promise<any> {
		requestPath = requestPath.replace(/\.\.\//g, '');
		requestPath = requestPath.replace( /^\/logo/, '' );

		const url = config.clusterUrl + '/api/assetsvc/v1/ns/kubeapps/assets' + requestPath + '/logo';
		const response = await axios.get( url, {
			responseType: 'arraybuffer',
			headers: this.getHeaders()
		} );

		return Buffer.from( response.data, 'binary' );
	}

	private getHeaders() {
		return {
			'Authorization': 'Bearer ' + config.clusterBearerToken,
			'Content-Type': 'application/json'
		};
	}
}